<?php

namespace Modules\Finance\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Core\Payments\Daraja;
use Modules\Core\Services\Settings;
use Modules\CRM\Models\Customer;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\MpesaTransaction;

/**
 * Matches customer M-Pesa payments received on the tenant's paybill/till (C2B) to customers
 * and invoices, and applies them as customer receipts through the Sales module.
 *
 * The ledger entry (Dr M-Pesa / Cr Accounts Receivable) is made by the Sales PaymentService;
 * this service only identifies the customer and links the M-Pesa record to the receipt.
 */
class MpesaReconciliationService
{
    public const PAYMENT_SERVICE = 'Modules\\Sales\\Services\\PaymentService';
    public const INVOICE_MODEL = 'Modules\\Sales\\Models\\Invoice';

    public function __construct(protected Settings $settings, protected AuditService $audit)
    {
    }

    public function unmatched(): Builder
    {
        return MpesaTransaction::query()->unmatched()->orderBy('transaction_time');
    }

    /**
     * Suggest who paid, from the account number (BillRefNumber) the customer typed:
     * an invoice number, a customer code, or a phone number; falling back to the paying MSISDN.
     *
     * @return array{customer: ?Customer, invoice: ?Model, reason: ?string}
     */
    public function suggest(MpesaTransaction $transaction): array
    {
        $ref = strtoupper(trim((string) $transaction->bill_ref_number));
        $none = ['customer' => null, 'invoice' => null, 'reason' => null];

        if ($ref !== '' && $this->salesInvoicesAvailable()) {
            $invoiceClass = self::INVOICE_MODEL;
            $invoice = $invoiceClass::query()->whereRaw('UPPER(number) = ?', [$ref])->first();

            if ($invoice && ($customer = $this->invoiceCustomer($invoice))) {
                return ['customer' => $customer, 'invoice' => $invoice, 'reason' => "Account number matches invoice {$invoice->number}"];
            }
        }

        if ($ref !== '') {
            $customer = Customer::query()->whereRaw('UPPER(code) = ?', [$ref])->first();

            if ($customer) {
                return ['customer' => $customer, 'invoice' => null, 'reason' => "Account number matches customer code {$customer->code}"];
            }

            if ($customer = $this->customerByPhone($ref)) {
                return ['customer' => $customer, 'invoice' => null, 'reason' => "Account number matches the phone number of {$customer->name}"];
            }
        }

        if (filled($transaction->msisdn) && ($customer = $this->customerByPhone((string) $transaction->msisdn))) {
            return ['customer' => $customer, 'invoice' => null, 'reason' => "Paying phone number belongs to {$customer->name}"];
        }

        return $none;
    }

    /** True when the Sales receipt service and its tables are installed for this workspace. */
    public function canApply(): bool
    {
        return class_exists(self::PAYMENT_SERVICE) && Schema::hasTable('receipts');
    }

    /**
     * Record the payment as a customer receipt (method 'mpesa', reference = M-Pesa code) and
     * mark the M-Pesa transaction matched. Optionally allocate it to an invoice.
     */
    public function applyToCustomer(MpesaTransaction $transaction, Customer $customer, ?Model $invoice = null, ?string $notes = null): Model
    {
        if ($transaction->status !== MpesaTransaction::STATUS_UNMATCHED) {
            throw new AccountingException("M-Pesa payment {$transaction->trans_id} has already been " . $transaction->status . '.');
        }

        if (! $this->canApply()) {
            throw new AccountingException('Customer receipts need the Sales module, which is not available in this workspace.');
        }

        return DB::transaction(function () use ($transaction, $customer, $invoice, $notes) {
            $locked = MpesaTransaction::query()->lockForUpdate()->findOrFail($transaction->id);

            if ($locked->status !== MpesaTransaction::STATUS_UNMATCHED) {
                throw new AccountingException("M-Pesa payment {$transaction->trans_id} was matched by someone else just now.");
            }

            $amount = (float) $locked->amount;
            $allocations = [];

            if ($invoice) {
                // Allocate up to the invoice balance; any excess stays on the customer's account as a credit.
                $due = $invoice->getAttribute('balance_due');
                $allocate = $due === null ? $amount : min($amount, (float) $due);
                $allocations = $allocate > 0 ? [$invoice->getKey() => $allocate] : [];
            }

            try {
                $receipt = app(self::PAYMENT_SERVICE)->receive(
                    $customer,
                    $amount,
                    'mpesa',
                    $locked->transaction_time->copy()->timezone('Africa/Nairobi')->toDateString(),
                    $locked->trans_id,
                    $allocations,
                    null,
                    $locked,
                    $notes ?: trim('M-Pesa ' . $locked->trans_id . ' from ' . ($locked->payer_name ?: $locked->msisdn)),
                );
            } catch (AccountingException $e) {
                throw $e;
            } catch (\DomainException $e) {
                // Sales business-rule errors (duplicate M-Pesa code, invoice of another customer...).
                throw new AccountingException($e->getMessage(), previous: $e);
            }

            $locked->forceFill([
                'status' => MpesaTransaction::STATUS_MATCHED,
                'matched_type' => $receipt->getMorphClass(),
                'matched_id' => $receipt->getKey(),
                'matched_at' => now(),
                'matched_by' => auth()->id(),
            ])->save();

            $this->audit->record($locked, 'matched', "Applied to {$customer->name} as " . ($receipt->number ?? ('receipt #' . $receipt->getKey())));
            $transaction->setRawAttributes($locked->getAttributes(), true);

            return $receipt;
        });
    }

    /** Link an M-Pesa payment to a document that already recorded it (e.g. a POS sale paid by STK). */
    public function markMatched(MpesaTransaction $transaction, Model $document, ?string $notes = null): MpesaTransaction
    {
        if ($transaction->status === MpesaTransaction::STATUS_MATCHED) {
            throw new AccountingException("M-Pesa payment {$transaction->trans_id} is already matched.");
        }

        $transaction->forceFill([
            'status' => MpesaTransaction::STATUS_MATCHED,
            'matched_type' => $document->getMorphClass(),
            'matched_id' => $document->getKey(),
            'matched_at' => now(),
            'matched_by' => auth()->id(),
            'notes' => $notes ?: $transaction->notes,
        ])->save();

        return $transaction;
    }

    /** Set aside a payment that is not a customer receipt (refund, test, owner deposit...). */
    public function ignore(MpesaTransaction $transaction, string $note): MpesaTransaction
    {
        if (trim($note) === '') {
            throw new AccountingException('Say why this payment is being ignored.');
        }

        if ($transaction->status === MpesaTransaction::STATUS_MATCHED) {
            throw new AccountingException("M-Pesa payment {$transaction->trans_id} is already applied to a receipt; void the receipt instead.");
        }

        $transaction->forceFill([
            'status' => MpesaTransaction::STATUS_IGNORED,
            'notes' => trim(($transaction->notes ? $transaction->notes . "\n" : '') . 'Ignored: ' . $note),
            'matched_at' => now(),
            'matched_by' => auth()->id(),
        ])->save();

        return $transaction;
    }

    /** Return an ignored payment to the unmatched queue. */
    public function restore(MpesaTransaction $transaction): MpesaTransaction
    {
        if ($transaction->status !== MpesaTransaction::STATUS_IGNORED) {
            throw new AccountingException('Only ignored payments can be restored.');
        }

        $transaction->forceFill(['status' => MpesaTransaction::STATUS_UNMATCHED, 'matched_at' => null, 'matched_by' => null])->save();

        return $transaction;
    }

    /** The C2B token in the callback URLs; generated on first use. */
    public function c2bToken(bool $rotate = false): string
    {
        $token = (string) $this->settings->get('mpesa.c2b_token');

        if ($rotate || $token === '') {
            $token = Str::random(40);
            $this->settings->set('mpesa.c2b_token', $token);
        }

        return $token;
    }

    /** @return array{confirmation: string, validation: string} */
    public function c2bUrls(?string $token = null): array
    {
        $token ??= $this->c2bToken();
        $domain = tenant()?->domains()->first()?->domain;
        $base = $domain ? 'https://' . $domain : rtrim((string) config('app.url'), '/');

        return [
            'confirmation' => "{$base}/api/mpesa/c2b/confirmation/{$token}",
            'validation' => "{$base}/api/mpesa/c2b/validation/{$token}",
        ];
    }

    /** Register this workspace's confirmation/validation URLs with Safaricom for its shortcode. */
    public function registerC2bUrls(): array
    {
        $key = (string) $this->settings->get('mpesa.consumer_key');
        $secret = (string) $this->settings->get('mpesa.consumer_secret');
        $shortcode = (string) $this->settings->get('mpesa.shortcode');

        if ($key === '' || $secret === '' || $shortcode === '') {
            throw new AccountingException('Enter the M-Pesa consumer key, consumer secret and shortcode first (Settings → Accounting).');
        }

        $daraja = new Daraja(
            $key, $secret, $shortcode, $this->settings->get('mpesa.passkey'),
            (string) $this->settings->get('mpesa.environment', 'sandbox'),
            (string) $this->settings->get('mpesa.shortcode_type', 'paybill'),
        );

        $urls = $this->c2bUrls();

        try {
            return $daraja->registerC2bUrls($urls['confirmation'], $urls['validation']);
        } catch (\RuntimeException $e) {
            throw new AccountingException($e->getMessage(), previous: $e);
        }
    }

    protected function salesInvoicesAvailable(): bool
    {
        return class_exists(self::INVOICE_MODEL) && Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'customer_id');
    }

    protected function invoiceCustomer(Model $invoice): ?Customer
    {
        return $invoice->getAttribute('customer_id') ? Customer::query()->find($invoice->getAttribute('customer_id')) : null;
    }

    protected function customerByPhone(string $value): ?Customer
    {
        try {
            $phone = Daraja::normalizePhone($value);
        } catch (\InvalidArgumentException) {
            return null;
        }

        // Phone numbers are stored in whatever format users typed them ("0722 000 111",
        // "+254-722..."): strip separators and compare on the last 9 digits.
        return Customer::query()
            ->whereNotNull('phone')
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '.', '') LIKE ?", ['%' . substr($phone, 3)])
            ->first();
    }
}
