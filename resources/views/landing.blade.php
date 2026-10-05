<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    @include('partials.public-head')
    <title>Vecna ERP · Run your whole business from one place</title>
    <meta name="description" content="Point of sale with M-Pesa, stock control, KRA-ready invoices and VAT returns, accounting and payroll for Kenyan businesses.">
</head>
<body class="min-h-full font-sans text-slate-100 antialiased selection:bg-brand-500/40">
@php
    $trialDays = config('vecna.trial_days');
    $modules = [
        ['shopping-cart', 'Point of Sale', 'Fast till with barcode scanning, split payments, M-Pesa STK Push, shifts with cash-up and 80 mm receipts.'],
        ['package', 'Inventory', 'Branches and stores, moving-average costing, stock adjustments and transfers, reorder alerts and a full stock card.'],
        ['file-text', 'Sales & Invoicing', 'Quotations, orders, tax invoices with KRA PINs, credit notes, customer payments and statements with aging.'],
        ['truck', 'Purchasing', 'Purchase orders, goods received notes and supplier bills matched three ways, with payments and AP aging.'],
        ['landmark', 'Accounting', 'Double-entry ledger, expenses with approval, VAT register and VAT3 return, P&L, balance sheet and cash flow.'],
        ['users', 'Customers & CRM', 'Customer and supplier records with credit limits and terms, leads, follow-ups and conversion.'],
        ['badge-check', 'HR & Payroll', 'Employees, leave with Kenyan public holidays, payroll with PAYE, SHIF, NSSF and Housing Levy, payslips.'],
        ['bar-chart-3', 'Reports', 'Sales by day and channel, product profitability, top customers, stock valuation and slow movers.'],
    ];
    $kenya = [
        ['smartphone', 'M-Pesa built in', 'STK Push at the till and paybill payments matched to invoices automatically.'],
        ['receipt', 'KRA-ready documents', 'Tax invoices with your KRA PIN, the customer’s PIN and VAT analysed at 16%, zero-rated and exempt.'],
        ['calculator', 'VAT returns in minutes', 'Monthly VAT3 summary and iTax sales and purchases schedules straight from your transactions.'],
        ['wallet', 'Statutory payroll', 'PAYE, SHIF, NSSF tiers, Housing Levy and NITA calculated with the rates in force for each month.'],
    ];
    $faqs = [
        ['Do I need to install anything?', 'No. Vecna runs in your browser on a computer, tablet or phone. Each business gets its own private workspace address.'],
        ['Is my data kept separate from other businesses?', 'Yes. Every workspace has its own database. Your users, settings and records are never stored alongside another business.'],
        ['Can I accept M-Pesa?', 'Yes. Enter your Daraja credentials in settings and Vecna sends STK Push requests from the till and records paybill payments against customers and invoices.'],
        ['Does it handle VAT and KRA requirements?', 'Invoices carry your KRA PIN and the buyer’s PIN, VAT is analysed by rate, and the VAT return page prepares the VAT3 figures and iTax schedules. KRA eTIMS submission is on our roadmap.'],
        ['What happens when my trial ends?', 'Choose a plan and pay by M-Pesa or card. If you do not, your workspace becomes read-only: nothing is deleted and you can still view and export everything.'],
        ['Can I have several branches?', 'Yes. Branch staff see only their branch, while owners and administrators see the whole business. The number of branches depends on your plan.'],
    ];
@endphp

    {{-- Navigation --}}
    <header id="nav" class="fixed inset-x-0 top-0 z-50 transition-colors duration-300">
        <nav class="mx-auto flex w-full max-w-[1440px] items-center justify-between px-6 py-4 lg:px-12">
            <a href="{{ url('/') }}" class="flex items-center gap-2">
                <span class="grid h-9 w-9 place-items-center rounded-xl bg-gradient-to-br from-brand-500 to-violet-600 font-display text-lg font-bold">V</span>
                <span class="font-display text-xl font-bold tracking-[0.18em]">VECNA</span>
            </a>
            <div class="hidden items-center gap-8 text-sm text-slate-300 lg:flex">
                <a href="#modules" class="transition hover:text-white">Modules</a>
                <a href="#kenya" class="transition hover:text-white">Made for Kenya</a>
                <a href="#how" class="transition hover:text-white">How it works</a>
                <a href="#pricing" class="transition hover:text-white">Pricing</a>
                <a href="#faq" class="transition hover:text-white">FAQ</a>
            </div>
            <div class="hidden items-center gap-3 lg:flex">
                <a href="{{ route('login') }}" class="rounded-lg px-4 py-2 text-sm font-medium text-slate-200 transition hover:bg-white/10">Sign in</a>
                <a href="{{ route('register') }}" class="rounded-lg bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-brand-600/30 transition hover:bg-brand-500">Start free trial</a>
            </div>
            <button type="button" data-mobile-menu-toggle class="rounded-lg p-2 text-slate-200 hover:bg-white/10 lg:hidden" aria-label="Open menu">
                <i data-lucide="menu" class="h-6 w-6"></i>
            </button>
        </nav>
        <div id="mobile-menu" class="hidden border-t border-white/10 bg-[#05070d]/95 px-6 pb-6 pt-2 backdrop-blur lg:hidden">
            <div class="flex flex-col gap-1 text-slate-200">
                @foreach (['modules' => 'Modules', 'kenya' => 'Made for Kenya', 'how' => 'How it works', 'pricing' => 'Pricing', 'faq' => 'FAQ'] as $anchor => $label)
                    <a href="#{{ $anchor }}" class="rounded-lg px-3 py-3 hover:bg-white/10">{{ $label }}</a>
                @endforeach
                <a href="{{ route('login') }}" class="rounded-lg px-3 py-3 hover:bg-white/10">Sign in</a>
                <a href="{{ route('register') }}" class="mt-2 rounded-lg bg-brand-600 px-3 py-3 text-center font-semibold text-white">Start free trial</a>
            </div>
        </div>
    </header>

    <main>
        {{-- Hero: full screen --}}
        <section class="relative flex min-h-screen w-full items-center overflow-hidden pt-24">
            <div class="aurora"><span></span><span></span><span></span></div>
            <div class="grid-fade"></div>

            <div class="relative mx-auto grid w-full max-w-[1440px] items-center gap-14 px-6 py-16 lg:grid-cols-12 lg:px-12">
                <div class="lg:col-span-6 xl:col-span-6">
                    <div class="reveal inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/5 px-4 py-1.5 text-xs font-semibold uppercase tracking-[0.2em] text-brand-300">
                        <span class="h-2 w-2 animate-pulse rounded-full bg-mpesa"></span> Built for Kenyan businesses
                    </div>
                    <h1 class="reveal reveal-delay-1 mt-6 font-display text-5xl font-bold leading-[1.05] sm:text-6xl xl:text-7xl">
                        <span class="text-gradient">Run your whole business</span><br>from one place.
                    </h1>
                    <p class="reveal reveal-delay-2 mt-6 max-w-xl text-lg leading-relaxed text-slate-300 xl:text-xl">
                        Sell at the till with M-Pesa, control stock across branches, send KRA-ready invoices, file VAT and run payroll, with books that always balance.
                    </p>
                    <div class="reveal reveal-delay-3 mt-10 flex flex-col gap-4 sm:flex-row">
                        <a href="{{ route('register') }}" class="group inline-flex items-center justify-center gap-2 rounded-xl bg-brand-600 px-7 py-4 text-base font-semibold text-white shadow-xl shadow-brand-600/30 transition hover:bg-brand-500">
                            Start your {{ $trialDays }}-day free trial
                            <i data-lucide="arrow-right" class="h-5 w-5 transition group-hover:translate-x-1"></i>
                        </a>
                        <a href="#pricing" class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/15 px-7 py-4 text-base font-semibold text-white transition hover:bg-white/10">
                            See pricing
                        </a>
                    </div>
                    <ul class="reveal reveal-delay-3 mt-8 flex flex-wrap gap-x-6 gap-y-2 text-sm text-slate-400">
                        <li class="flex items-center gap-2"><i data-lucide="check" class="h-4 w-4 text-mpesa"></i> No card needed</li>
                        <li class="flex items-center gap-2"><i data-lucide="check" class="h-4 w-4 text-mpesa"></i> Ready in under a minute</li>
                        <li class="flex items-center gap-2"><i data-lucide="check" class="h-4 w-4 text-mpesa"></i> Pay monthly by M-Pesa</li>
                    </ul>
                </div>

                {{-- Product preview (illustrative) --}}
                <div class="relative lg:col-span-6 xl:col-span-6">
                    <div class="reveal reveal-delay-2 float-slow relative mx-auto w-full max-w-2xl">
                        <div class="glass overflow-hidden rounded-3xl shadow-2xl shadow-black/60">
                            <div class="flex items-center gap-2 border-b border-white/10 px-5 py-3">
                                <span class="h-3 w-3 rounded-full bg-red-400/80"></span><span class="h-3 w-3 rounded-full bg-amber-400/80"></span><span class="h-3 w-3 rounded-full bg-emerald-400/80"></span>
                                <span class="ml-3 rounded-md bg-white/5 px-3 py-1 text-xs text-slate-400">yourbusiness.vecna.co.ke/app</span>
                            </div>
                            <div class="grid gap-4 p-5 sm:grid-cols-3">
                                @foreach ([['Sales today', 'KES 84,250', '+12% vs yesterday', 'text-emerald-400'], ['Gross profit', 'KES 21,940', '26.0% margin', 'text-brand-300'], ['VAT due 20th', 'KES 9,312', 'October return', 'text-amber-300']] as [$label, $value, $hint, $color])
                                    <div class="rounded-2xl border border-white/10 bg-white/[0.04] p-4">
                                        <div class="text-xs text-slate-400">{{ $label }}</div>
                                        <div class="mt-1 font-display text-xl font-bold">{{ $value }}</div>
                                        <div class="mt-1 text-xs {{ $color }}">{{ $hint }}</div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="px-5 pb-5">
                                <div class="rounded-2xl border border-white/10 bg-white/[0.03] p-4">
                                    <div class="mb-3 flex items-center justify-between text-xs text-slate-400"><span>Sales this week</span><span>POS · Invoices</span></div>
                                    <div class="flex h-36 items-end gap-3">
                                        @foreach ([45, 62, 50, 78, 66, 92, 84] as $i => $h)
                                            <div class="flex flex-1 flex-col items-center gap-2">
                                                <div class="w-full rounded-t-lg bg-gradient-to-t from-brand-600 to-violet-500" style="height: {{ $h }}%"></div>
                                                <span class="text-[10px] text-slate-500">{{ ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$i] }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="glass absolute -bottom-6 -left-4 hidden items-center gap-3 rounded-2xl px-4 py-3 shadow-xl sm:flex">
                            <span class="grid h-10 w-10 place-items-center rounded-xl bg-mpesa/20 text-mpesa"><i data-lucide="smartphone" class="h-5 w-5"></i></span>
                            <div>
                                <div class="text-sm font-semibold">M-Pesa payment received</div>
                                <div class="text-xs text-slate-400">SJK4X7Q2PL · KES 2,350 · Till 1</div>
                            </div>
                        </div>
                        <div class="glass absolute -right-4 -top-6 hidden items-center gap-3 rounded-2xl px-4 py-3 shadow-xl sm:flex">
                            <span class="grid h-10 w-10 place-items-center rounded-xl bg-brand-500/20 text-brand-300"><i data-lucide="scale" class="h-5 w-5"></i></span>
                            <div>
                                <div class="text-sm font-semibold">Trial balance</div>
                                <div class="text-xs text-emerald-400">Balanced to the cent</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <a href="#kenya" class="absolute bottom-6 left-1/2 hidden -translate-x-1/2 flex-col items-center gap-2 text-xs text-slate-500 transition hover:text-slate-300 md:flex">
                Scroll <i data-lucide="chevrons-down" class="h-5 w-5 animate-bounce"></i>
            </a>
        </section>

        {{-- Made for Kenya --}}
        <section id="kenya" class="relative w-full border-y border-white/5 bg-gradient-to-b from-[#070b16] to-[#05070d] py-24">
            <div class="mx-auto w-full max-w-[1440px] px-6 lg:px-12">
                <div class="reveal mx-auto max-w-3xl text-center">
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-brand-300">Made for Kenya</p>
                    <h2 class="mt-3 font-display text-4xl font-bold sm:text-5xl">Local rules, handled for you</h2>
                    <p class="mt-4 text-lg text-slate-400">Vecna speaks M-Pesa, KRA and the Employment Act, so your team can focus on customers instead of spreadsheets.</p>
                </div>
                <div class="mt-16 grid gap-6 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach ($kenya as $i => [$icon, $title, $text])
                        <div class="reveal reveal-delay-{{ $i % 4 }} glass card-hover rounded-3xl p-8">
                            <span class="grid h-14 w-14 place-items-center rounded-2xl bg-gradient-to-br from-brand-500/25 to-violet-500/25 text-brand-300 ring-1 ring-white/10">
                                <i data-lucide="{{ $icon }}" class="h-7 w-7"></i>
                            </span>
                            <h3 class="mt-6 font-display text-xl font-semibold">{{ $title }}</h3>
                            <p class="mt-3 leading-relaxed text-slate-400">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Modules --}}
        <section id="modules" class="relative w-full py-28">
            <div class="mx-auto w-full max-w-[1440px] px-6 lg:px-12">
                <div class="reveal flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
                    <div class="max-w-2xl">
                        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-brand-300">Everything connected</p>
                        <h2 class="mt-3 font-display text-4xl font-bold sm:text-5xl">One system instead of five</h2>
                    </div>
                    <p class="max-w-xl text-lg text-slate-400">A sale at the till updates stock, the ledger, VAT and your reports at the same moment. No exporting, no re-typing, no reconciling at month end.</p>
                </div>
                <div class="mt-16 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($modules as $i => [$icon, $title, $text])
                        <div class="reveal reveal-delay-{{ $i % 4 }} glass card-hover group flex flex-col rounded-3xl p-7">
                            <span class="grid h-12 w-12 place-items-center rounded-xl bg-white/5 text-brand-300 ring-1 ring-white/10 transition group-hover:bg-brand-600 group-hover:text-white">
                                <i data-lucide="{{ $icon }}" class="h-6 w-6"></i>
                            </span>
                            <h3 class="mt-5 font-display text-lg font-semibold">{{ $title }}</h3>
                            <p class="mt-2 text-sm leading-relaxed text-slate-400">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Books that balance --}}
        <section class="relative w-full overflow-hidden py-28">
            <div class="absolute inset-0 bg-gradient-to-r from-brand-600/15 via-violet-600/10 to-transparent"></div>
            <div class="relative mx-auto grid w-full max-w-[1440px] items-center gap-14 px-6 lg:grid-cols-2 lg:px-12">
                <div class="reveal">
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-brand-300">Accounting you can trust</p>
                    <h2 class="mt-3 font-display text-4xl font-bold sm:text-5xl">Your books balance. Always.</h2>
                    <p class="mt-5 text-lg leading-relaxed text-slate-400">Every sale, bill, payment, stock movement and payroll run posts a balanced double entry automatically. Your accountant gets clean records, and you get numbers you can make decisions with.</p>
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    @foreach ([
                        ['lock', 'Tamper-proof', 'Posted entries can’t be edited or deleted. Corrections are reversals, so the history stays intact.'],
                        ['boxes', 'Stock that reconciles', 'Stock value always equals the Inventory account, using moving-average cost.'],
                        ['history', 'Full audit trail', 'Who created, approved, paid or voided each document, and when.'],
                        ['calendar-check', 'Period locking', 'Close a month once it’s reported, so nobody changes figures you’ve already filed.'],
                    ] as $i => [$icon, $title, $text])
                        <div class="reveal reveal-delay-{{ $i }} glass rounded-2xl p-6">
                            <i data-lucide="{{ $icon }}" class="h-6 w-6 text-brand-300"></i>
                            <h3 class="mt-4 font-semibold">{{ $title }}</h3>
                            <p class="mt-2 text-sm leading-relaxed text-slate-400">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- How it works --}}
        <section id="how" class="relative w-full py-28">
            <div class="mx-auto w-full max-w-[1440px] px-6 lg:px-12">
                <div class="reveal mx-auto max-w-2xl text-center">
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-brand-300">How it works</p>
                    <h2 class="mt-3 font-display text-4xl font-bold sm:text-5xl">Up and running today</h2>
                </div>
                <div class="relative mt-16 grid gap-8 lg:grid-cols-3">
                    <div class="absolute left-0 right-0 top-10 hidden h-px bg-gradient-to-r from-transparent via-white/15 to-transparent lg:block"></div>
                    @foreach ([
                        ['1', 'Create your workspace', 'Pick a name and address. Your chart of accounts, VAT setup and roles are ready instantly.'],
                        ['2', 'Add products and team', 'Import or type your products and opening stock, then invite cashiers, storekeepers and your accountant.'],
                        ['3', 'Start selling', 'Open a till shift, take M-Pesa and cash, send invoices, and watch reports update live.'],
                    ] as $i => [$num, $title, $text])
                        <div class="reveal reveal-delay-{{ $i }} relative text-center">
                            <div class="mx-auto grid h-20 w-20 place-items-center rounded-full border border-white/10 bg-[#0a0f1d] font-display text-3xl font-bold text-brand-300 shadow-lg shadow-brand-600/20">{{ $num }}</div>
                            <h3 class="mt-6 font-display text-xl font-semibold">{{ $title }}</h3>
                            <p class="mx-auto mt-3 max-w-sm leading-relaxed text-slate-400">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Pricing --}}
        <section id="pricing" class="relative w-full border-t border-white/5 bg-gradient-to-b from-[#05070d] to-[#070b16] py-28">
            <div class="mx-auto w-full max-w-[1440px] px-6 lg:px-12">
                <div class="reveal mx-auto max-w-2xl text-center">
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-brand-300">Pricing</p>
                    <h2 class="mt-3 font-display text-4xl font-bold sm:text-5xl">Simple plans that grow with you</h2>
                    <p class="mt-4 text-lg text-slate-400">Prices in Kenya Shillings, VAT inclusive. Every plan starts with a {{ $trialDays }}-day free trial.</p>
                </div>

                <div class="mt-16 grid gap-8 lg:grid-cols-{{ max(1, min(3, $plans->count())) }}">
                    @forelse ($plans as $i => $plan)
                        @php
                            $limits = $plan->features['limits'] ?? [];
                            $fmt = fn ($v) => $v === null || (int) $v < 0 ? 'Unlimited' : ((int) $v === 0 ? '—' : number_format((int) $v));
                        @endphp
                        <div @class([
                            'reveal relative flex flex-col rounded-3xl p-8 xl:p-10 card-hover',
                            'reveal-delay-' . ($i % 3),
                            'glass' => ! $plan->is_featured,
                            'bg-gradient-to-b from-brand-600/30 to-violet-600/10 ring-2 ring-brand-500 shadow-2xl shadow-brand-600/30' => $plan->is_featured,
                        ])>
                            @if ($plan->is_featured)
                                <span class="absolute -top-4 left-1/2 -translate-x-1/2 rounded-full bg-brand-600 px-4 py-1 text-xs font-bold uppercase tracking-wider">Most popular</span>
                            @endif
                            <h3 class="font-display text-2xl font-bold">{{ $plan->name }}</h3>
                            <p class="mt-2 min-h-[3rem] text-sm text-slate-400">{{ $plan->description }}</p>
                            <div class="mt-6 flex items-baseline gap-2">
                                <span class="text-lg text-slate-400">KES</span>
                                <span class="font-display text-5xl font-bold">{{ number_format((float) $plan->price) }}</span>
                                <span class="text-slate-400">/month</span>
                            </div>
                            @if ($plan->yearly_price)
                                <p class="mt-1 text-xs text-slate-500">or KES {{ number_format((float) $plan->yearly_price) }} a year</p>
                            @endif

                            <dl class="mt-8 grid grid-cols-3 gap-3 rounded-2xl border border-white/10 bg-black/20 p-4 text-center">
                                <div><dt class="text-[11px] uppercase tracking-wide text-slate-500">Users</dt><dd class="mt-1 font-semibold">{{ $fmt($limits['max_users'] ?? null) }}</dd></div>
                                <div><dt class="text-[11px] uppercase tracking-wide text-slate-500">Branches</dt><dd class="mt-1 font-semibold">{{ $fmt($limits['max_locations'] ?? null) }}</dd></div>
                                <div><dt class="text-[11px] uppercase tracking-wide text-slate-500">Payroll</dt><dd class="mt-1 font-semibold">{{ $fmt($limits['max_employees'] ?? null) }}</dd></div>
                            </dl>

                            <ul class="mt-8 flex-1 space-y-3 text-sm">
                                @foreach ($plan->highlights ?? [] as $highlight)
                                    <li class="flex gap-3"><i data-lucide="check-circle-2" class="h-5 w-5 shrink-0 text-brand-400"></i><span class="text-slate-300">{{ $highlight }}</span></li>
                                @endforeach
                            </ul>

                            <a href="{{ route('register', ['plan' => $plan->slug]) }}" @class([
                                'mt-10 inline-flex w-full items-center justify-center gap-2 rounded-xl px-6 py-4 font-semibold transition',
                                'bg-brand-600 text-white hover:bg-brand-500' => $plan->is_featured,
                                'border border-white/15 text-white hover:bg-white/10' => ! $plan->is_featured,
                            ])>
                                Start free trial <i data-lucide="arrow-right" class="h-4 w-4"></i>
                            </a>
                        </div>
                    @empty
                        <p class="text-center text-slate-400 lg:col-span-3">Plans are being updated. Please check back shortly.</p>
                    @endforelse
                </div>
            </div>
        </section>

        {{-- FAQ --}}
        <section id="faq" class="relative w-full py-28">
            <div class="mx-auto grid w-full max-w-[1440px] gap-12 px-6 lg:grid-cols-3 lg:px-12">
                <div class="reveal">
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-brand-300">FAQ</p>
                    <h2 class="mt-3 font-display text-4xl font-bold">Questions, answered</h2>
                    <p class="mt-4 text-slate-400">Something else? Write to <a href="mailto:{{ config('vecna.support_email') }}" class="text-brand-300 underline-offset-4 hover:underline">{{ config('vecna.support_email') }}</a>.</p>
                </div>
                <div class="space-y-4 lg:col-span-2">
                    @foreach ($faqs as $i => [$question, $answer])
                        <details class="reveal glass group rounded-2xl p-6 open:ring-1 open:ring-brand-500/40" @if ($i === 0) open @endif>
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold">
                                {{ $question }}
                                <i data-lucide="plus" class="h-5 w-5 shrink-0 text-slate-400 transition group-open:rotate-45"></i>
                            </summary>
                            <p class="mt-4 leading-relaxed text-slate-400">{{ $answer }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Final call to action --}}
        <section class="relative w-full overflow-hidden py-32">
            <div class="aurora opacity-60"><span></span><span></span><span></span></div>
            <div class="relative mx-auto w-full max-w-4xl px-6 text-center">
                <h2 class="reveal font-display text-4xl font-bold sm:text-6xl">Ready when you are.</h2>
                <p class="reveal reveal-delay-1 mt-6 text-xl text-slate-300">Create your workspace and make your first sale today.</p>
                <div class="reveal reveal-delay-2 mt-10 flex flex-col justify-center gap-4 sm:flex-row">
                    <a href="{{ route('register') }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-white px-8 py-4 font-semibold text-slate-900 transition hover:bg-slate-200">
                        Start free trial <i data-lucide="arrow-right" class="h-5 w-5"></i>
                    </a>
                    <a href="mailto:{{ config('vecna.sales_email') }}?subject=Vecna%20ERP%20demo" class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/20 px-8 py-4 font-semibold transition hover:bg-white/10">
                        <i data-lucide="calendar" class="h-5 w-5"></i> Book a demo
                    </a>
                </div>
            </div>
        </section>
    </main>

    <footer class="w-full border-t border-white/10 bg-[#04060b]">
        <div class="mx-auto flex w-full max-w-[1440px] flex-col items-center justify-between gap-6 px-6 py-10 text-sm text-slate-500 md:flex-row lg:px-12">
            <div class="flex items-center gap-2">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-gradient-to-br from-brand-500 to-violet-600 font-display font-bold text-white">V</span>
                <span>&copy; {{ date('Y') }} Vecna ERP. Made in Nairobi.</span>
            </div>
            <div class="flex flex-wrap items-center justify-center gap-6">
                <a href="#pricing" class="hover:text-slate-300">Pricing</a>
                <a href="#faq" class="hover:text-slate-300">FAQ</a>
                <a href="{{ route('login') }}" class="hover:text-slate-300">Sign in</a>
                <a href="mailto:{{ config('vecna.support_email') }}" class="hover:text-slate-300">Support</a>
            </div>
        </div>
    </footer>

    <script>
        // Solid navigation bar after scrolling, and the mobile menu.
        const nav = document.getElementById('nav');
        const onScroll = () => {
            const scrolled = window.scrollY > 20;
            nav.classList.toggle('bg-[#05070d]/85', scrolled);
            nav.classList.toggle('backdrop-blur-lg', scrolled);
            nav.classList.toggle('border-b', scrolled);
            nav.classList.toggle('border-white/10', scrolled);
        };
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();

        const menu = document.getElementById('mobile-menu');
        document.querySelector('[data-mobile-menu-toggle]')?.addEventListener('click', () => menu.classList.toggle('hidden'));
        menu.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => menu.classList.add('hidden')));
    </script>
</body>
</html>
