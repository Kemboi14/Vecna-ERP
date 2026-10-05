@php
    use Modules\Core\Support\Money;
    $shift = $this->shift;
    $priced = $this->priced;
@endphp
<div class="pos-terminal" x-data x-on:pos-print-receipt.window="window.open($event.detail.url, 'pos-receipt', 'width=420,height=700')">
    <style>
        .pos-terminal { --pos-gap: 1rem; }
        .pos-grid { display: grid; gap: var(--pos-gap); grid-template-columns: 1fr; }
        @media (min-width: 900px) { .pos-grid { grid-template-columns: minmax(0, 3fr) minmax(320px, 2fr); } }
        .pos-card { background: #fff; border-radius: .75rem; box-shadow: 0 1px 2px rgba(0,0,0,.06); border: 1px solid rgba(0,0,0,.06); padding: 1rem; }
        .dark .pos-card { background: rgb(17 24 39); border-color: rgba(255,255,255,.08); }
        .pos-products { display: grid; gap: .6rem; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); max-height: 62vh; overflow-y: auto; }
        .pos-product { text-align: left; border-radius: .6rem; padding: .7rem; border: 1px solid rgba(0,0,0,.08); background: rgba(0,0,0,.02); min-height: 92px; touch-action: manipulation; }
        .pos-product:hover { border-color: rgb(16 185 129); }
        .pos-product:active { transform: scale(.98); }
        .dark .pos-product { background: rgba(255,255,255,.03); border-color: rgba(255,255,255,.1); }
        .pos-input { width: 100%; border-radius: .5rem; border: 1px solid rgba(0,0,0,.15); padding: .55rem .75rem; background: transparent; }
        .dark .pos-input { border-color: rgba(255,255,255,.15); color: #fff; }
        .pos-input:focus { outline: 2px solid rgb(16 185 129); outline-offset: 0; }
        .pos-btn { display: inline-flex; align-items: center; justify-content: center; gap: .35rem; border-radius: .5rem; padding: .55rem .9rem; font-weight: 600; font-size: .875rem; border: 1px solid rgba(0,0,0,.12); touch-action: manipulation; }
        .dark .pos-btn { border-color: rgba(255,255,255,.15); }
        .pos-btn-primary { background: rgb(5 150 105); color: #fff; border-color: rgb(5 150 105); }
        .pos-btn-primary:disabled { opacity: .5; }
        .pos-btn-danger { color: rgb(220 38 38); }
        .pos-pill { border-radius: 9999px; padding: .25rem .75rem; font-size: .8rem; border: 1px solid rgba(0,0,0,.12); white-space: nowrap; }
        .pos-pill-active { background: rgb(5 150 105); color: #fff; border-color: rgb(5 150 105); }
        .pos-row { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
        .pos-cart { max-height: 34vh; overflow-y: auto; }
        .pos-qty { width: 4.5rem; text-align: center; }
        .pos-total { font-size: 1.6rem; font-weight: 700; }
        .pos-muted { color: rgb(107 114 128); font-size: .78rem; }
        .pos-methods { display: grid; grid-template-columns: repeat(4, 1fr); gap: .35rem; }
    </style>

    @if (! $shift)
        {{-- Open-shift gate --}}
        <div class="pos-card" style="max-width: 28rem; margin: 2rem auto;">
            <h2 class="text-lg font-semibold">Open a shift to start selling</h2>
            <p class="pos-muted" style="margin:.25rem 0 1rem">Count the float in the drawer and enter it below.</p>

            @if ($registers->isEmpty())
                <p class="text-sm">No registers are set up yet. Add one under Point of Sale &rarr; Registers.</p>
            @else
                <label class="text-sm font-medium">Register</label>
                <select wire:model="registerId" class="pos-input" style="margin-bottom:.75rem">
                    <option value="">Choose…</option>
                    @foreach ($registers as $register)
                        <option value="{{ $register->id }}">{{ $register->name }} — {{ $register->location?->name }}</option>
                    @endforeach
                </select>
                <label class="text-sm font-medium">Opening float (KES)</label>
                <input type="number" step="0.01" min="0" wire:model="openingFloat" class="pos-input" style="margin-bottom:1rem">
                <button type="button" wire:click="openShift" class="pos-btn pos-btn-primary" style="width:100%">Open shift</button>
            @endif
        </div>
    @else
        <div class="pos-row" style="margin-bottom: .75rem; flex-wrap: wrap;">
            <div class="text-sm">
                <strong>{{ $shift->register?->name }}</strong> · {{ $shift->register?->location?->name }} ·
                Shift {{ $shift->number }} since {{ $shift->opened_at->format('H:i') }}
            </div>
            <div style="display:flex; gap:.5rem; flex-wrap:wrap">
                @if ($lastSaleId)
                    <a class="pos-btn" target="_blank" href="{{ route('pos.receipt', ['sale' => $lastSaleId, 'print' => 1]) }}">Reprint last receipt</a>
                @endif
                <a class="pos-btn" href="{{ \Modules\POS\Filament\Resources\PosShiftResource::getUrl('view', ['record' => $shift->id], panel: 'app') }}">Close shift / Z-report</a>
            </div>
        </div>

        <div class="pos-grid">
            {{-- Catalogue --}}
            <div class="pos-card">
                <input
                    type="search"
                    autofocus
                    x-init="$el.focus()"
                    x-on:pos-focus-search.window="$el.focus()"
                    wire:model.live.debounce.250ms="search"
                    wire:keydown.enter.prevent="scan"
                    placeholder="Scan barcode or type name / SKU, then Enter"
                    class="pos-input"
                    style="font-size:1.05rem; margin-bottom:.75rem"
                >

                <div style="display:flex; gap:.4rem; overflow-x:auto; margin-bottom:.75rem; padding-bottom:.25rem">
                    <button type="button" wire:click="$set('categoryId', null)" class="pos-pill {{ $categoryId ? '' : 'pos-pill-active' }}">All</button>
                    @foreach ($categories as $category)
                        <button type="button" wire:click="$set('categoryId', {{ $category->id }})" class="pos-pill {{ $categoryId === $category->id ? 'pos-pill-active' : '' }}">{{ $category->name }}</button>
                    @endforeach
                </div>

                <div class="pos-products">
                    @forelse ($products as $product)
                        @php $qty = (float) ($stock[$product->id] ?? 0); @endphp
                        <button type="button" wire:key="p-{{ $product->id }}" wire:click="addProduct({{ $product->id }})" class="pos-product">
                            <div class="text-sm font-semibold" style="line-height:1.2">{{ $product->name }}</div>
                            <div class="pos-muted">{{ $product->sku }}</div>
                            <div class="pos-row" style="margin-top:.35rem">
                                <span class="text-sm font-bold" style="color: rgb(5 150 105)">{{ Money::format($product->selling_price) }}</span>
                                @if ($product->isStockItem())
                                    <span class="pos-muted" style="{{ $qty <= 0 ? 'color: rgb(220 38 38)' : '' }}">{{ rtrim(rtrim(number_format($qty, 3), '0'), '.') ?: '0' }}</span>
                                @endif
                            </div>
                        </button>
                    @empty
                        <p class="pos-muted">No products match.</p>
                    @endforelse
                </div>
            </div>

            {{-- Cart & payment --}}
            <div style="display:flex; flex-direction:column; gap: var(--pos-gap)">
                <div class="pos-card">
                    <div class="pos-row" style="margin-bottom:.5rem">
                        <h3 class="font-semibold">Cart</h3>
                        <div style="display:flex; gap:.35rem">
                            <button type="button" wire:click="hold" class="pos-btn" @disabled(empty($cart))>Hold</button>
                            <button type="button" wire:click="resetSale" wire:confirm="Clear this cart?" class="pos-btn pos-btn-danger" @disabled(empty($cart))>Clear</button>
                        </div>
                    </div>

                    @if (! empty($held))
                        <div style="display:flex; gap:.35rem; flex-wrap:wrap; margin-bottom:.5rem">
                            @foreach ($held as $i => $h)
                                <span class="pos-pill">
                                    <button type="button" wire:click="recall({{ $i }})">{{ $h['label'] }} ({{ $h['held_at'] }})</button>
                                    <button type="button" wire:click="discardHeld({{ $i }})" wire:confirm="Discard this held cart?" title="Discard">&times;</button>
                                </span>
                            @endforeach
                        </div>
                    @endif

                    <div class="pos-cart">
                        @forelse ($cart as $i => $line)
                            @php $p = $priced['lines'][$i] ?? null; @endphp
                            <div wire:key="c-{{ $i }}-{{ $line['product_id'] }}" style="padding:.5rem 0; border-bottom:1px solid rgba(127,127,127,.15)">
                                <div class="pos-row">
                                    <div class="text-sm font-medium">{{ $line['name'] }}</div>
                                    <div class="text-sm font-semibold">{{ $p ? Money::format($p['total']) : '—' }}</div>
                                </div>
                                <div class="pos-row" style="margin-top:.3rem">
                                    <div style="display:flex; align-items:center; gap:.25rem">
                                        <button type="button" class="pos-btn" style="padding:.3rem .6rem" wire:click="decrement({{ $i }})">−</button>
                                        <input type="number" step="0.001" min="0" class="pos-input pos-qty" wire:model.blur="cart.{{ $i }}.quantity">
                                        <button type="button" class="pos-btn" style="padding:.3rem .6rem" wire:click="increment({{ $i }})">+</button>
                                    </div>
                                    <div style="display:flex; align-items:center; gap:.25rem">
                                        <span class="pos-muted">@ {{ number_format($line['unit_price'], 2) }} · disc %</span>
                                        <input type="number" step="0.5" min="0" max="100" class="pos-input" style="width:4rem; padding:.3rem" wire:model.blur="cart.{{ $i }}.discount_percent">
                                        <button type="button" class="pos-btn pos-btn-danger" style="padding:.3rem .5rem" wire:click="removeLine({{ $i }})" title="Remove">&times;</button>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <p class="pos-muted" style="padding:1.5rem 0; text-align:center">Scan or tap a product to start a sale.</p>
                        @endforelse
                    </div>

                    @if ($priced['error'])
                        <p class="text-sm" style="color: rgb(220 38 38); margin-top:.5rem">{{ $priced['error'] }}</p>
                    @endif

                    <div style="margin-top:.75rem">
                        @if ($this->discount > 0)
                            <div class="pos-row text-sm"><span>Discounts</span><span>−{{ Money::format($this->discount) }}</span></div>
                        @endif
                        <div class="pos-row text-sm"><span>VAT included</span><span>{{ Money::format($this->vat) }}</span></div>
                        <div class="pos-row"><span class="font-semibold">Total</span><span class="pos-total">{{ Money::format($this->total) }}</span></div>
                    </div>
                </div>

                <div class="pos-card">
                    {{-- Customer --}}
                    @if ($customerId || $customerName)
                        <div class="pos-row text-sm" style="margin-bottom:.5rem">
                            <span>Customer: <strong>{{ $customerName }}</strong></span>
                            <button type="button" class="pos-btn" style="padding:.2rem .5rem" wire:click="clearCustomer">Walk-in</button>
                        </div>
                    @else
                        <input type="search" class="pos-input" style="margin-bottom:.35rem" placeholder="Customer (optional): name, phone or KRA PIN" wire:model.live.debounce.300ms="customerSearch">
                        @foreach ($customers as $c)
                            <button type="button" class="pos-pill" style="margin:.15rem" wire:click="selectCustomer({{ $c->id }})">{{ $c->name }}{{ $c->kra_pin ? ' · ' . $c->kra_pin : '' }}</button>
                        @endforeach
                    @endif
                    <div style="display:grid; grid-template-columns: 1fr 1fr; gap:.4rem; margin-bottom:.75rem">
                        <input type="text" class="pos-input" placeholder="Name on receipt" wire:model.blur="customerName">
                        <input type="text" class="pos-input" placeholder="KRA PIN (tax receipt)" wire:model.blur="customerPin" style="text-transform:uppercase">
                    </div>

                    {{-- Tenders --}}
                    <div class="pos-methods" style="margin-bottom:.5rem">
                        @foreach (['cash' => 'Cash', 'mpesa_stk' => 'M-Pesa STK', 'mpesa' => 'M-Pesa code', 'card' => 'Card'] as $key => $label)
                            <button type="button" wire:click="$set('payMethod', '{{ $key }}')" class="pos-pill {{ $payMethod === $key ? 'pos-pill-active' : '' }}">{{ $label }}</button>
                        @endforeach
                    </div>

                    @if ($payMethod === 'mpesa_stk')
                        @if ($pendingStk)
                            <div wire:poll.2s="pollStk" class="text-sm" style="padding:.6rem; border-radius:.5rem; background: rgba(16,185,129,.1); margin-bottom:.5rem">
                                Waiting for {{ $pendingStk->phone }} to approve {{ Money::format($pendingStk->amount) }}…
                                <button type="button" class="pos-btn" style="padding:.2rem .5rem; margin-left:.5rem" wire:click="cancelStk">Cancel</button>
                            </div>
                        @else
                            <div style="display:grid; grid-template-columns: 1fr 7rem auto; gap:.4rem; margin-bottom:.5rem">
                                <input type="tel" class="pos-input" placeholder="07XX XXX XXX" wire:model="stkPhone">
                                <input type="number" step="1" class="pos-input" placeholder="{{ floor($this->balanceDue) }}" wire:model="payAmount">
                                <button type="button" class="pos-btn pos-btn-primary" wire:click="sendStk" wire:loading.attr="disabled">Send</button>
                            </div>
                        @endif
                    @else
                        <div style="display:grid; grid-template-columns: {{ in_array($payMethod, ['mpesa', 'card']) ? '1fr 1fr auto' : '1fr auto' }}; gap:.4rem; margin-bottom:.5rem">
                            <input type="number" step="0.01" class="pos-input" placeholder="{{ number_format($this->balanceDue, 2, '.', '') }}" wire:model="payAmount" wire:keydown.enter="addPayment">
                            @if (in_array($payMethod, ['mpesa', 'card']))
                                <input type="text" class="pos-input" style="text-transform:uppercase" placeholder="{{ $payMethod === 'mpesa' ? 'M-Pesa code' : 'Approval code' }}" wire:model="payReference">
                            @endif
                            <button type="button" class="pos-btn" wire:click="addPayment">Add</button>
                        </div>
                        @if ($payMethod === 'cash')
                            <div style="display:flex; gap:.35rem; flex-wrap:wrap; margin-bottom:.5rem">
                                <button type="button" class="pos-pill" wire:click="exactCash">Exact</button>
                                @foreach ([100, 200, 500, 1000, 2000] as $note)
                                    <button type="button" class="pos-pill" wire:click="quickCash({{ $note }})">{{ number_format($note) }}</button>
                                @endforeach
                            </div>
                        @endif
                    @endif

                    @foreach ($payments as $i => $payment)
                        <div class="pos-row text-sm" wire:key="pay-{{ $i }}">
                            <span>{{ $methods[$payment['method']] ?? $payment['method'] }} {{ $payment['reference'] ? '· ' . $payment['reference'] : '' }}</span>
                            <span>{{ Money::format($payment['amount']) }}
                                @unless ($payment['mpesa_request_id'])
                                    <button type="button" class="pos-btn-danger" wire:click="removePayment({{ $i }})">&times;</button>
                                @endunless
                            </span>
                        </div>
                    @endforeach

                    <div class="pos-row" style="margin-top:.5rem">
                        <span class="text-sm">{{ $this->change > 0 ? 'Change' : 'Balance due' }}</span>
                        <span class="font-bold" style="font-size:1.2rem; {{ $this->change > 0 ? 'color: rgb(5 150 105)' : '' }}">{{ Money::format($this->change > 0 ? $this->change : $this->balanceDue) }}</span>
                    </div>

                    <button type="button" wire:click="complete" wire:loading.attr="disabled" wire:target="complete"
                        class="pos-btn pos-btn-primary" style="width:100%; margin-top:.75rem; padding: .9rem; font-size:1.05rem"
                        @disabled(empty($cart) || $priced['error'] || $pendingStk)>
                        <span wire:loading.remove wire:target="complete">Complete sale {{ $this->total > 0 ? '· ' . Money::format($this->total) : '' }}</span>
                        <span wire:loading wire:target="complete">Saving…</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
