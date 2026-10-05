<?php

namespace Modules\POS\Http\Livewire;

use Filament\Notifications\Notification;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Customer;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Inventory\Exceptions\InsufficientStockException;
use Modules\Inventory\Models\Category;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Stock;
use Modules\POS\Exceptions\PosException;
use Modules\POS\Models\PosMpesaRequest;
use Modules\POS\Models\PosRegister;
use Modules\POS\Models\PosShift;
use Modules\POS\Models\SalePayment;
use Modules\POS\Services\CheckoutService;
use Modules\POS\Services\MpesaStkService;
use Modules\POS\Services\ShiftService;

/**
 * Till screen: open-shift gate, product search/scan, cart, split tenders (cash, M-Pesa STK,
 * M-Pesa code, card), hold/recall and checkout. All money rules live in the services;
 * this component only collects input.
 */
class PosTerminal extends Component
{
    protected const HELD_KEY = 'pos.held_carts';

    public ?int $shiftId = null;

    // Open-shift gate
    public ?int $registerId = null;

    public string $openingFloat = '0';

    // Catalogue
    public string $search = '';

    public ?int $categoryId = null;

    /** @var list<array<string, mixed>> */
    public array $cart = [];

    // Customer / tax receipt
    public ?int $customerId = null;

    public string $customerSearch = '';

    public string $customerName = '';

    public string $customerPin = '';

    /** @var list<array<string, mixed>> */
    public array $payments = [];

    public string $payMethod = 'cash';

    public string $payAmount = '';

    public string $payReference = '';

    public string $stkPhone = '';

    public ?int $pendingStkId = null;

    public string $clientUuid = '';

    public ?int $lastSaleId = null;

    public function mount(): void
    {
        $this->shiftId = PosShift::openFor(auth()->id())?->id;
        $this->registerId = PosRegister::query()->active()->whereDoesntHave('openShift')->value('id');
        $this->clientUuid = (string) Str::uuid();
    }

    #[Computed]
    public function shift(): ?PosShift
    {
        return $this->shiftId ? PosShift::query()->with('register.location')->find($this->shiftId) : null;
    }

    // ----- shift -------------------------------------------------------------------------

    public function openShift(): void
    {
        $register = PosRegister::query()->find($this->registerId);

        if (! $register) {
            $this->error('Choose a register.');

            return;
        }

        try {
            $shift = app(ShiftService::class)->open($register, (float) $this->openingFloat);
            $this->shiftId = $shift->id;
            unset($this->shift);
            Notification::make()->success()->title("Shift {$shift->number} opened")->send();
        } catch (PosException $e) {
            $this->error($e->getMessage());
        }
    }

    // ----- catalogue & cart --------------------------------------------------------------

    /** Enter in the search box: exact barcode/SKU adds the item at once (scanner flow). */
    public function scan(): void
    {
        $term = trim($this->search);

        if ($term === '') {
            return;
        }

        $product = Product::query()->active()
            ->where(fn ($q) => $q->where('barcode', $term)->orWhere('sku', strtoupper($term)))
            ->first();

        if (! $product) {
            $matches = $this->searchQuery()->limit(2)->get();
            $product = $matches->count() === 1 ? $matches->first() : null;
        }

        if ($product) {
            $this->addProduct($product->id);
            $this->search = '';
        } else {
            $this->error("No single product matches \"{$term}\". Pick it from the list.");
        }
    }

    public function addProduct(int $productId): void
    {
        $product = Product::query()->active()->find($productId);

        if (! $product) {
            $this->error('That product is not available.');

            return;
        }

        foreach ($this->cart as $index => $line) {
            if ((int) $line['product_id'] === $product->id) {
                $this->cart[$index]['quantity'] = (float) $line['quantity'] + 1;
                $this->warnStock($index);

                return;
            }
        }

        $this->cart[] = [
            'product_id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'unit_price' => (float) $product->selling_price,
            'quantity' => 1,
            'discount_percent' => 0,
            'tax_category' => $product->tax_category,
            'type' => $product->type,
        ];
        $this->warnStock(array_key_last($this->cart));
    }

    public function increment(int $index): void
    {
        if (isset($this->cart[$index])) {
            $this->cart[$index]['quantity'] = (float) $this->cart[$index]['quantity'] + 1;
            $this->warnStock($index);
        }
    }

    public function decrement(int $index): void
    {
        if (! isset($this->cart[$index])) {
            return;
        }

        $quantity = (float) $this->cart[$index]['quantity'] - 1;
        $quantity > 0 ? $this->cart[$index]['quantity'] = $quantity : $this->removeLine($index);
    }

    public function removeLine(int $index): void
    {
        unset($this->cart[$index]);
        $this->cart = array_values($this->cart);
    }

    public function updatedCart(mixed $value, string $key): void
    {
        [$index, $field] = array_pad(explode('.', $key), 2, null);

        if ($field === 'quantity' && isset($this->cart[$index]) && (float) $value <= 0) {
            $this->removeLine((int) $index);
        }
    }

    // ----- customer ----------------------------------------------------------------------

    public function selectCustomer(int $customerId): void
    {
        $customer = Customer::query()->active()->find($customerId);

        if ($customer) {
            $this->customerId = $customer->id;
            $this->customerName = $customer->name;
            $this->customerPin = (string) $customer->kra_pin;
            $this->customerSearch = '';
            $this->stkPhone = $this->stkPhone ?: (string) $customer->phone;
        }
    }

    public function clearCustomer(): void
    {
        $this->customerId = null;
        $this->customerName = '';
        $this->customerPin = '';
    }

    // ----- payments ----------------------------------------------------------------------

    public function quickCash(float $amount): void
    {
        $this->payments[] = ['method' => 'cash', 'amount' => $amount, 'reference' => null, 'mpesa_request_id' => null, 'phone' => null];
    }

    public function exactCash(): void
    {
        if ($this->balanceDue > 0) {
            $this->quickCash($this->balanceDue);
        }
    }

    public function addPayment(): void
    {
        $amount = $this->payAmount !== '' ? Money::round($this->payAmount) : $this->balanceDue;

        if ($amount <= 0) {
            $this->error('Enter the amount received.');

            return;
        }

        if ($this->payMethod === 'mpesa' && ! preg_match('/^[A-Z0-9]{10}$/', strtoupper(trim($this->payReference)))) {
            $this->error('Enter the 10-character M-Pesa confirmation code from the customer\'s SMS.');

            return;
        }

        $this->payments[] = [
            'method' => $this->payMethod,
            'amount' => $amount,
            'reference' => filled($this->payReference) ? strtoupper(trim($this->payReference)) : null,
            'mpesa_request_id' => null,
            'phone' => null,
        ];
        $this->payAmount = '';
        $this->payReference = '';
    }

    public function removePayment(int $index): void
    {
        unset($this->payments[$index]);
        $this->payments = array_values($this->payments);
    }

    public function sendStk(): void
    {
        $amount = $this->payAmount !== '' ? (float) $this->payAmount : floor($this->balanceDue);

        try {
            $request = app(MpesaStkService::class)->initiate($this->stkPhone, $amount, $this->shift, $this->clientUuid);
            $this->pendingStkId = $request->id;
            $this->payAmount = '';
            Notification::make()->info()->title('M-Pesa prompt sent')->body("Ask the customer to enter their PIN on {$request->phone}.")->send();
        } catch (PosException $e) {
            $this->error($e->getMessage());
        }
    }

    /** Polled every 2 s while an STK prompt is pending. */
    public function pollStk(): void
    {
        $request = $this->pendingStkId ? PosMpesaRequest::query()->find($this->pendingStkId) : null;

        if (! $request || $request->isPending()) {
            return;
        }

        $this->pendingStkId = null;

        if ($request->isUsable()) {
            $this->payments[] = [
                'method' => 'mpesa',
                'amount' => (float) $request->amount,
                'reference' => $request->mpesa_receipt,
                'mpesa_request_id' => $request->id,
                'phone' => $request->phone,
            ];
            Notification::make()->success()->title("M-Pesa {$request->mpesa_receipt} received")->body(Money::format($request->amount))->send();
        } else {
            $this->error('M-Pesa payment not completed: ' . ($request->result_desc ?: $request->status));
        }
    }

    public function cancelStk(): void
    {
        if ($request = PosMpesaRequest::query()->find($this->pendingStkId)) {
            app(MpesaStkService::class)->cancel($request);
        }

        $this->pendingStkId = null;
    }

    // ----- hold / recall -----------------------------------------------------------------

    public function hold(): void
    {
        if ($this->cart === []) {
            return;
        }

        if (collect($this->payments)->contains(fn ($p) => $p['method'] !== 'cash')) {
            $this->error('This cart has M-Pesa or card payments. Complete it instead of holding it.');

            return;
        }

        $held = session(self::HELD_KEY, []);
        $held[] = [
            'held_at' => now()->format('H:i'),
            'label' => $this->customerName ?: 'Cart ' . (count($held) + 1),
            'cart' => $this->cart,
            'customer' => [$this->customerId, $this->customerName, $this->customerPin],
            'client_uuid' => $this->clientUuid,
        ];
        session([self::HELD_KEY => $held]);

        $this->resetSale();
        Notification::make()->success()->title('Cart held')->send();
    }

    public function recall(int $index): void
    {
        $held = session(self::HELD_KEY, []);

        if (! isset($held[$index])) {
            return;
        }

        if ($this->cart !== []) {
            $this->error('Hold or complete the current cart before recalling another.');

            return;
        }

        $entry = $held[$index];
        array_splice($held, $index, 1);
        session([self::HELD_KEY => $held]);

        $this->cart = $entry['cart'];
        [$this->customerId, $this->customerName, $this->customerPin] = $entry['customer'];
        $this->clientUuid = $entry['client_uuid'];
        $this->payments = [];
    }

    public function discardHeld(int $index): void
    {
        $held = session(self::HELD_KEY, []);
        array_splice($held, $index, 1);
        session([self::HELD_KEY => $held]);
    }

    // ----- checkout ----------------------------------------------------------------------

    public function complete(): void
    {
        if (! $this->shift) {
            $this->error('Open a shift first.');

            return;
        }

        if ($this->pendingStkId) {
            $this->error('An M-Pesa prompt is still pending. Wait for it or cancel it.');

            return;
        }

        $payments = $this->payments;

        // No tender entered: treat as exact cash (the most common counter sale).
        if ($payments === [] && $this->total > 0) {
            $payments[] = ['method' => 'cash', 'amount' => $this->total];
        }

        try {
            $sale = app(CheckoutService::class)->complete(
                $this->checkoutCart(),
                $payments,
                $this->customerId ? Customer::query()->find($this->customerId) : null,
                $this->shift,
                $this->clientUuid,
                ['customer_name' => $this->customerName ?: null, 'customer_kra_pin' => $this->customerPin ?: null],
            );
        } catch (PosException|InsufficientStockException|AccountingException $e) {
            $this->error($e->getMessage());

            return;
        }

        $this->lastSaleId = $sale->id;
        $this->resetSale();

        Notification::make()->success()
            ->title("Sale {$sale->number} completed")
            ->body((float) $sale->change_due > 0 ? 'Change due: ' . Money::format($sale->change_due) : Money::format($sale->total))
            ->persistent()
            ->send();

        $this->dispatch('pos-print-receipt', url: route('pos.receipt', ['sale' => $sale->id, 'print' => 1]));
    }

    public function resetSale(): void
    {
        $this->cart = [];
        $this->payments = [];
        $this->clearCustomer();
        $this->payAmount = '';
        $this->payReference = '';
        $this->pendingStkId = null;
        $this->clientUuid = (string) Str::uuid();
    }

    // ----- totals ------------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    protected function checkoutCart(): array
    {
        return array_map(fn ($line) => [
            'product_id' => (int) $line['product_id'],
            'quantity' => (float) $line['quantity'],
            'unit_price' => (float) $line['unit_price'],
            'discount_percent' => (float) ($line['discount_percent'] ?: 0),
        ], $this->cart);
    }

    /** @return array{lines: list<array<string, mixed>>, error: ?string} */
    #[Computed]
    public function priced(): array
    {
        if ($this->cart === []) {
            return ['lines' => [], 'error' => null];
        }

        try {
            return ['lines' => app(CheckoutService::class)->priceLines($this->checkoutCart()), 'error' => null];
        } catch (PosException $e) {
            return ['lines' => [], 'error' => $e->getMessage()];
        }
    }

    public function getTotalProperty(): float
    {
        return Money::round(array_sum(array_column($this->priced['lines'], 'total')));
    }

    public function getVatProperty(): float
    {
        return Money::round(array_sum(array_column($this->priced['lines'], 'vat')));
    }

    public function getDiscountProperty(): float
    {
        return Money::round(array_sum(array_column($this->priced['lines'], 'discount_amount')));
    }

    public function getPaidProperty(): float
    {
        return Money::round(array_sum(array_map(fn ($p) => (float) $p['amount'], $this->payments)));
    }

    public function getBalanceDueProperty(): float
    {
        return max(0, Money::round($this->total - $this->paid));
    }

    public function getChangeProperty(): float
    {
        return max(0, Money::round($this->paid - $this->total));
    }

    // ----- helpers -----------------------------------------------------------------------

    protected function searchQuery()
    {
        $term = trim($this->search);

        return Product::query()->active()
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('sku', 'like', '%' . strtoupper($term) . '%')
                ->orWhere('barcode', $term)))
            ->when($this->categoryId, fn ($q) => $q->where('category_id', $this->categoryId))
            ->orderBy('name');
    }

    protected function warnStock(int $index): void
    {
        $line = $this->cart[$index] ?? null;

        if (! $line || $line['type'] !== Product::TYPE_STOCK || ! $this->shift) {
            return;
        }

        $available = (float) Stock::query()->withoutGlobalScopes()
            ->where('product_id', $line['product_id'])
            ->where('location_id', $this->shift->location_id)
            ->value('quantity');

        if ((float) $line['quantity'] > $available) {
            Notification::make()->warning()
                ->title("Only {$available} {$line['name']} in stock here")
                ->send();
        }
    }

    protected function error(string $message): void
    {
        Notification::make()->danger()->title($message)->send();
    }

    public function render()
    {
        $products = $this->shiftId ? $this->searchQuery()->limit(48)->get() : collect();
        $stock = $this->shift
            ? Stock::query()->withoutGlobalScopes()->where('location_id', $this->shift->location_id)
                ->whereIn('product_id', $products->pluck('id'))->pluck('quantity', 'product_id')
            : collect();

        return view('pos::livewire.pos-terminal', [
            'products' => $products,
            'stock' => $stock,
            'categories' => Category::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'registers' => PosRegister::query()->active()->with('location')->orderBy('name')->get(),
            'customers' => strlen(trim($this->customerSearch)) >= 2
                ? Customer::query()->active()->where(fn ($q) => $q
                    ->where('name', 'like', '%' . trim($this->customerSearch) . '%')
                    ->orWhere('phone', 'like', '%' . trim($this->customerSearch) . '%')
                    ->orWhere('kra_pin', strtoupper(trim($this->customerSearch))))->limit(8)->get()
                : collect(),
            'held' => session(self::HELD_KEY, []),
            'methods' => SalePayment::METHODS,
            'pendingStk' => $this->pendingStkId ? PosMpesaRequest::query()->find($this->pendingStkId) : null,
        ]);
    }
}
