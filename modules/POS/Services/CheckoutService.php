<?php

namespace Modules\POS\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Services\Settings;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Customer;
use Modules\Finance\Models\MpesaTransaction;
use Modules\Finance\Models\VatTransaction;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\Ledger;
use Modules\Finance\Services\PostingService;
use Modules\Finance\Services\VatCalculationService;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Services\InventoryService;
use Modules\POS\Exceptions\PosException;
use Modules\POS\Models\PosMpesaRequest;
use Modules\POS\Models\PosShift;
use Modules\POS\Models\Sale;
use Modules\POS\Models\SalePayment;

/**
 * Completes a POS sale in one transaction: prices and VAT, stock issue, payments,
 * ledger posting, VAT register and audit.
 *
 * Cart line:   ['product_id' => 1, 'quantity' => 2, 'unit_price' => null|float, 'discount_percent' => 0]
 *              (unit_price defaults to the product's selling price; it is VAT-inclusive when
 *              the "finance.prices_include_vat" setting is on)
 * Payment:     ['method' => 'cash'|'mpesa'|'card'|'bank', 'amount' => 500,
 *               'reference' => 'SGR7AB12CD' (M-Pesa code / card approval), 'mpesa_request_id' => 12, 'phone' => '07...']
 *
 * Ledger:  Dr payment accounts (cash net of change)  / Cr Sales Revenue (stock) + Service Revenue (services), net
 *                                                     / Cr VAT Output
 *          Dr Cost of Goods Sold / Cr Inventory (at moving average cost)
 *
 * Idempotency: the terminal sends a client-generated UUID per cart. A second submit with the
 * same UUID returns the sale already recorded, never a second charge.
 */
class CheckoutService
{
    public const DEFAULT_MAX_DISCOUNT_PERCENT = 10;

    public function __construct(
        protected Settings $settings,
        protected VatCalculationService $vat,
        protected InventoryService $inventory,
        protected PostingService $posting,
        protected Ledger $ledger,
        protected AuditService $audit,
    ) {
    }

    /**
     * @param array<int, array<string, mixed>> $cart
     * @param array<int, array<string, mixed>> $payments
     * @param array{customer_name?: ?string, customer_kra_pin?: ?string, customer_phone?: ?string, notes?: ?string} $options
     */
    public function complete(
        array $cart,
        array $payments,
        ?Customer $customer,
        PosShift $shift,
        ?string $clientUuid = null,
        array $options = [],
    ): Sale {
        if ($clientUuid !== null && ($existing = $this->findByUuid($clientUuid))) {
            return $existing;
        }

        /** @var User|null $user */
        $user = auth()->user();

        if (! $user) {
            throw new PosException('Sign in to make a sale.');
        }

        $shift = PosShift::query()->withoutGlobalScopes()->findOrFail($shift->id);

        if (! $shift->isOpen()) {
            throw new PosException("Shift {$shift->number} is closed. Open a new shift to continue selling.");
        }

        if ((int) $shift->user_id !== (int) $user->id) {
            throw new PosException("Shift {$shift->number} belongs to another cashier. Open your own shift.");
        }

        $pricesIncludeVat = (bool) $this->settings->get('finance.prices_include_vat', true);
        $lines = $this->priceLines($cart, $pricesIncludeVat, $user);

        $total = Money::round(array_sum(array_column($lines, 'total')));

        if ($total <= 0) {
            throw new PosException('The sale total must be greater than zero.');
        }

        $tenders = $this->preparePayments($payments, $total);
        $snapshot = $this->customerSnapshot($customer, $options);

        try {
            return DB::transaction(fn () => $this->record(
                $lines, $tenders, $customer, $shift, $user, $clientUuid, $snapshot, $pricesIncludeVat, $options['notes'] ?? null,
            ));
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent submit of the same cart won the race: return its sale.
            if ($clientUuid !== null && ($existing = $this->findByUuid($clientUuid))) {
                return $existing;
            }

            throw $e;
        }
    }

    public function findByUuid(string $clientUuid): ?Sale
    {
        return Sale::query()->withoutGlobalScopes()->where('client_uuid', $clientUuid)->first();
    }

    public function maxDiscountPercent(): float
    {
        return (float) $this->settings->get('pos.max_discount_percent', self::DEFAULT_MAX_DISCOUNT_PERCENT);
    }

    /**
     * Price a cart (also used by the terminal to show live totals).
     *
     * @param array<int, array<string, mixed>> $cart
     * @return list<array<string, mixed>>
     */
    public function priceLines(array $cart, ?bool $pricesIncludeVat = null, ?User $user = null): array
    {
        $pricesIncludeVat ??= (bool) $this->settings->get('finance.prices_include_vat', true);
        $user ??= auth()->user();

        if ($cart === []) {
            throw new PosException('The cart is empty. Add at least one item.');
        }

        $maxDiscount = $this->maxDiscountPercent();
        $mayOverride = $user?->can('pos.void') ?? false;
        $products = Product::query()->whereIn('id', array_filter(array_map(fn ($l) => (int) ($l['product_id'] ?? 0), $cart)))->get()->keyBy('id');
        $lines = [];

        foreach (array_values($cart) as $index => $line) {
            $product = $products->get((int) ($line['product_id'] ?? 0));

            if (! $product) {
                throw new PosException('Line ' . ($index + 1) . ': the product no longer exists.');
            }

            if (! $product->is_active) {
                throw new PosException("{$product->name} is not available for sale (inactive).");
            }

            $quantity = round((float) ($line['quantity'] ?? 0), 3);

            if ($quantity <= 0) {
                throw new PosException("Quantity for {$product->name} must be greater than zero.");
            }

            $listPrice = Money::round($product->selling_price);
            $unitPrice = isset($line['unit_price']) && $line['unit_price'] !== '' ? Money::round($line['unit_price']) : $listPrice;

            if ($unitPrice <= 0) {
                throw new PosException("{$product->name} has no selling price. Enter a price for it.");
            }

            $discountPercent = round((float) ($line['discount_percent'] ?? 0), 2);

            if ($discountPercent < 0 || $discountPercent > 100) {
                throw new PosException("Discount on {$product->name} must be between 0% and 100%.");
            }

            // Effective discount against the list price (a lowered price counts as a discount).
            $effective = $listPrice > 0 ? (1 - ($unitPrice * (1 - $discountPercent / 100)) / $listPrice) * 100 : $discountPercent;

            if ($effective > $maxDiscount + 0.001 && ! $mayOverride) {
                throw new PosException(sprintf(
                    'The %s%% discount on %s is above the %s%% limit. A supervisor with the POS void permission must apply it.',
                    rtrim(rtrim(number_format($effective, 2), '0'), '.'), $product->name, rtrim(rtrim(number_format($maxDiscount, 2), '0'), '.'),
                ));
            }

            $category = $product->tax_category ?: VatCalculationService::STANDARD;
            $amounts = $this->vat->line($quantity, $unitPrice, $discountPercent, $category, $pricesIncludeVat);
            $priceReduction = max(0, Money::round(($listPrice - $unitPrice) * $quantity));

            $lines[] = [
                'product' => $product,
                'product_id' => $product->id,
                'description' => $product->name,
                'product_type' => $product->type,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'list_price' => $listPrice,
                'discount_percent' => $discountPercent,
                'discount_amount' => Money::round($amounts['discount'] + $priceReduction),
                'tax_category' => $category,
                'vat_rate' => $amounts['rate'],
                'net' => $amounts['net'],
                'vat' => $amounts['vat'],
                'total' => $amounts['gross'],
            ];
        }

        return $lines;
    }

    /**
     * Validate tenders against the total. Non-cash tenders may not exceed the total; cash may
     * (the excess is change).
     *
     * @param array<int, array<string, mixed>> $payments
     * @return array{tenders: list<array<string, mixed>>, tendered: float, change: float}
     */
    protected function preparePayments(array $payments, float $total): array
    {
        $nonCash = [];
        $cashTendered = 0.0;
        $codes = [];

        foreach ($payments as $payment) {
            $method = (string) ($payment['method'] ?? '');
            $amount = Money::round($payment['amount'] ?? 0);

            if (! array_key_exists($method, SalePayment::METHODS)) {
                throw new PosException("Unknown payment method \"{$method}\".");
            }

            if ($amount <= 0) {
                continue;
            }

            if ($method === SalePayment::METHOD_CASH) {
                $cashTendered = Money::round($cashTendered + $amount);

                continue;
            }

            $tender = [
                'method' => $method,
                'amount' => $amount,
                'reference' => filled($payment['reference'] ?? null) ? strtoupper(trim((string) $payment['reference'])) : null,
                'phone' => $payment['phone'] ?? null,
                'mpesa_request_id' => $payment['mpesa_request_id'] ?? null,
            ];

            if ($method === SalePayment::METHOD_MPESA) {
                $tender = $this->validateMpesa($tender);

                if (isset($codes[$tender['reference']])) {
                    throw new PosException("M-Pesa code {$tender['reference']} is entered twice.");
                }

                $codes[$tender['reference']] = true;
            }

            $nonCash[] = $tender;
        }

        $nonCashTotal = Money::round(array_sum(array_column($nonCash, 'amount')));
        $paid = Money::round($nonCashTotal + $cashTendered);

        if ($nonCashTotal > $total + 0.004) {
            throw new PosException(sprintf(
                'Non-cash payments (%s) are more than the sale total (%s). Only cash can be overpaid; change is given in cash.',
                Money::format($nonCashTotal), Money::format($total),
            ));
        }

        if ($paid + 0.004 < $total) {
            throw new PosException(sprintf(
                'Payment of %s is %s short of the total %s.',
                Money::format($paid), Money::format($total - $paid), Money::format($total),
            ));
        }

        $tenders = $nonCash;
        $cashApplied = Money::round($total - $nonCashTotal);

        if ($cashApplied > 0) {
            array_unshift($tenders, [
                'method' => SalePayment::METHOD_CASH,
                'amount' => $cashApplied,
                'tendered' => $cashTendered,
                'reference' => null,
                'phone' => null,
                'mpesa_request_id' => null,
            ]);
        }

        return [
            'tenders' => $tenders,
            'tendered' => $paid,
            'change' => Money::round($cashTendered - $cashApplied),
        ];
    }

    /** @param array<string, mixed> $tender */
    protected function validateMpesa(array $tender): array
    {
        if ($tender['mpesa_request_id']) {
            $request = PosMpesaRequest::query()->find($tender['mpesa_request_id']);

            if (! $request || ! $request->isSuccessful()) {
                throw new PosException('The M-Pesa prompt has not been paid yet. Wait for the confirmation or use another method.');
            }

            if ($request->sale_id !== null) {
                throw new PosException("M-Pesa payment {$request->mpesa_receipt} is already used on another sale.");
            }

            if (! Money::equals((float) $request->amount, $tender['amount'])) {
                throw new PosException(sprintf('M-Pesa payment %s was for %s, not %s.',
                    $request->mpesa_receipt, Money::format($request->amount), Money::format($tender['amount'])));
            }

            $tender['reference'] = $request->mpesa_receipt;
            $tender['phone'] ??= $request->phone;

            return $tender;
        }

        $code = $tender['reference'];

        if (! $code || ! preg_match('/^[A-Z0-9]{10}$/', $code)) {
            throw new PosException('Enter the 10-character M-Pesa confirmation code (for example SGR7AB12CD).');
        }

        $this->assertMpesaCodeUnused($code);

        $transaction = MpesaTransaction::query()->where('trans_id', $code)->first();

        if ($transaction) {
            if ($transaction->status !== MpesaTransaction::STATUS_UNMATCHED) {
                throw new PosException("M-Pesa payment {$code} has already been applied or was marked as ignored.");
            }

            if (! Money::equals((float) $transaction->amount, $tender['amount'])) {
                throw new PosException(sprintf('M-Pesa payment %s was for %s, not %s.',
                    $code, Money::format($transaction->amount), Money::format($tender['amount'])));
            }
        }

        return $tender;
    }

    protected function assertMpesaCodeUnused(string $code): void
    {
        $used = SalePayment::query()
            ->where('method', SalePayment::METHOD_MPESA)
            ->where('reference', $code)
            ->where('status', SalePayment::STATUS_COMPLETED)
            ->with('sale:id,number')
            ->first();

        if ($used) {
            throw new PosException("M-Pesa code {$code} has already been used on sale {$used->sale?->number}.");
        }
    }

    /** @return array{name: ?string, pin: ?string, phone: ?string} */
    protected function customerSnapshot(?Customer $customer, array $options): array
    {
        $pin = filled($options['customer_kra_pin'] ?? null) ? strtoupper(trim((string) $options['customer_kra_pin'])) : $customer?->kra_pin;

        if ($pin !== null && ! preg_match('/^[AP]\d{9}[A-Z]$/', $pin)) {
            throw new PosException("{$pin} is not a valid KRA PIN (format A123456789B).");
        }

        $name = filled($options['customer_name'] ?? null) ? trim((string) $options['customer_name']) : $customer?->name;

        return [
            'name' => $name,
            'pin' => $pin,
            'phone' => filled($options['customer_phone'] ?? null) ? trim((string) $options['customer_phone']) : $customer?->phone,
        ];
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param array{tenders: list<array<string, mixed>>, tendered: float, change: float} $tenders
     */
    protected function record(
        array $lines,
        array $tenders,
        ?Customer $customer,
        PosShift $shift,
        User $user,
        ?string $clientUuid,
        array $snapshot,
        bool $pricesIncludeVat,
        ?string $notes,
    ): Sale {
        $shift = PosShift::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($shift->id);

        if (! $shift->isOpen()) {
            throw new PosException("Shift {$shift->number} was closed. Open a new shift to continue selling.");
        }

        $soldAt = now();
        $allowNegative = (bool) $this->settings->get('pos.allow_negative_stock', false);

        $sale = new Sale(['notes' => $notes]);
        $sale->forceFill([
            'number' => DocumentNumber::next('POS', $soldAt),
            'client_uuid' => $clientUuid,
            'shift_id' => $shift->id,
            'register_id' => $shift->register_id,
            'location_id' => $shift->location_id,
            'customer_id' => $customer?->id,
            'user_id' => $user->id,
            'sold_at' => $soldAt,
            'status' => Sale::STATUS_COMPLETED,
            'prices_include_vat' => $pricesIncludeVat,
            'subtotal' => Money::round(array_sum(array_column($lines, 'net'))),
            'discount_total' => Money::round(array_sum(array_column($lines, 'discount_amount'))),
            'vat_total' => Money::round(array_sum(array_column($lines, 'vat'))),
            'total' => Money::round(array_sum(array_column($lines, 'total'))),
            'amount_tendered' => $tenders['tendered'],
            'change_due' => $tenders['change'],
            'customer_name' => $snapshot['name'],
            'customer_kra_pin' => $snapshot['pin'],
            'customer_phone' => $snapshot['phone'],
        ])->save();

        $revenue = ['sales_revenue' => 0.0, 'service_revenue' => 0.0];
        $costTotal = 0.0;

        foreach ($lines as $line) {
            /** @var Product $product */
            $product = $line['product'];
            unset($line['product']);

            $item = $sale->items()->create($line);

            $movement = $this->inventory->issue(
                $product, $shift->location_id, (float) $line['quantity'], 'sale', $sale, $sale->number,
                allowNegative: $allowNegative,
            );

            if ($movement) {
                $cost = Money::round(-(float) $movement->total_cost);
                $item->forceFill(['unit_cost' => (float) $movement->unit_cost, 'cost_total' => $cost])->save();
                $costTotal += $cost;
            }

            $account = $product->isStockItem() ? 'sales_revenue' : 'service_revenue';
            $revenue[$account] += (float) $line['net'];
        }

        $debits = [];

        foreach ($tenders['tenders'] as $tender) {
            $payment = $this->recordPayment($sale, $tender, $user);
            $debits[] = [
                'account' => $payment->account_id,
                'debit' => (float) $payment->amount,
                'description' => "{$payment->method_label} received" . ($payment->reference ? " ({$payment->reference})" : ''),
            ];
        }

        $journal = $debits;

        foreach ($revenue as $account => $amount) {
            $journal[] = ['account' => $account, 'credit' => Money::round($amount), 'description' => "POS sale {$sale->number}"];
        }

        $journal[] = ['account' => 'vat_output', 'credit' => (float) $sale->vat_total, 'description' => "Output VAT {$sale->number}"];

        if ($costTotal > 0) {
            $journal[] = ['account' => 'cogs', 'debit' => Money::round($costTotal), 'description' => "Cost of sales {$sale->number}"];
            $journal[] = ['account' => 'inventory', 'credit' => Money::round($costTotal), 'description' => "Stock sold {$sale->number}"];
        }

        $entry = $this->posting->post(
            date: $soldAt,
            description: "POS sale {$sale->number} - " . $sale->counterpartyName(),
            lines: $journal,
            source: $sale,
            reference: $sale->number,
            branchId: $sale->branch_id,
        );

        $this->vat->record(
            VatTransaction::OUTPUT, $sale, $soldAt, $sale->number,
            $this->vat->summarise($lines), $sale->counterpartyName(), $sale->customer_kra_pin, $entry->id,
        );

        $sale->forceFill(['journal_entry_id' => $entry->id, 'cost_total' => Money::round($costTotal)])->save();

        $this->audit->record($sale, 'completed', sprintf(
            'POS sale %s of %s on shift %s', $sale->number, Money::format($sale->total), $shift->number,
        ));

        return $sale->refresh()->load(['items', 'payments']);
    }

    /** @param array<string, mixed> $tender */
    protected function recordPayment(Sale $sale, array $tender, User $user): SalePayment
    {
        $account = $this->ledger->paymentAccount($tender['method']);
        $mpesaTransactionId = null;

        if ($tender['method'] === SalePayment::METHOD_MPESA) {
            if ($tender['mpesa_request_id']) {
                $request = PosMpesaRequest::query()->lockForUpdate()->findOrFail($tender['mpesa_request_id']);

                if (! $request->isUsable()) {
                    throw new PosException("M-Pesa payment {$request->mpesa_receipt} is already used on another sale.");
                }

                $request->forceFill(['sale_id' => $sale->id])->save();
                $transaction = $request->mpesa_transaction_id ? MpesaTransaction::query()->lockForUpdate()->find($request->mpesa_transaction_id) : null;
            } else {
                $this->assertMpesaCodeUnused($tender['reference']);
                $transaction = MpesaTransaction::query()->lockForUpdate()->where('trans_id', $tender['reference'])->first();

                if ($transaction && $transaction->status !== MpesaTransaction::STATUS_UNMATCHED) {
                    throw new PosException("M-Pesa payment {$tender['reference']} has already been applied.");
                }

                // Cashier-typed confirmation code: record it so a later C2B confirmation of the
                // same code (idempotent on TransID) finds it already matched.
                $transaction ??= MpesaTransaction::create([
                    'trans_id' => $tender['reference'],
                    'transaction_type' => 'Manual entry',
                    'amount' => $tender['amount'],
                    'shortcode' => $this->settings->get('mpesa.shortcode'),
                    'bill_ref_number' => $sale->number,
                    'msisdn' => $tender['phone'],
                    'payer_name' => $sale->customer_name,
                    'transaction_time' => now(),
                    'source' => 'manual',
                    'status' => MpesaTransaction::STATUS_UNMATCHED,
                    'notes' => "Entered by {$user->name} at the POS",
                ]);
            }

            if ($transaction) {
                if ($transaction->status !== MpesaTransaction::STATUS_UNMATCHED) {
                    throw new PosException("M-Pesa payment {$transaction->trans_id} has already been applied.");
                }

                $transaction->forceFill([
                    'status' => MpesaTransaction::STATUS_MATCHED,
                    'matched_type' => $sale->getMorphClass(),
                    'matched_id' => $sale->id,
                    'matched_at' => now(),
                    'matched_by' => $user->id,
                ])->save();
                $mpesaTransactionId = $transaction->id;
            }
        }

        return $sale->payments()->create([
            'method' => $tender['method'],
            'amount' => $tender['amount'],
            'tendered' => $tender['tendered'] ?? null,
            'reference' => $tender['reference'],
            'phone' => $tender['phone'],
            'account_id' => $account->id,
            'mpesa_transaction_id' => $mpesaTransactionId,
            'mpesa_request_id' => $tender['mpesa_request_id'],
        ]);
    }
}
