<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    @include('partials.public-head')
    <title>@yield('title', 'Vecna ERP')</title>
    <meta name="description" content="@yield('description', 'Point of sale, inventory, invoicing, accounting and payroll for Kenyan businesses.')">
</head>
<body class="h-full font-sans text-slate-100 antialiased selection:bg-brand-500/40">
    <div class="grid min-h-screen w-full lg:grid-cols-12">
        {{-- Brand panel (desktop) --}}
        <aside class="relative hidden overflow-hidden border-r border-white/10 bg-[#070b16] lg:col-span-5 lg:flex xl:col-span-5">
            <div class="aurora"><span></span><span></span><span></span></div>
            <div class="grid-fade"></div>
            <div class="relative flex w-full flex-col justify-between p-12 xl:p-16">
                <a href="{{ url('/') }}" class="flex items-center gap-2">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-gradient-to-br from-brand-500 to-violet-600 font-display text-lg font-bold">V</span>
                    <span class="font-display text-xl font-bold tracking-[0.18em]">VECNA</span>
                </a>

                <div class="reveal">
                    <h2 class="font-display text-4xl font-bold leading-tight xl:text-5xl">@yield('aside-title', 'Run your whole business from one place.')</h2>
                    <p class="mt-5 max-w-md text-lg text-slate-300">@yield('aside-text', 'Point of sale with M-Pesa, stock, KRA-ready invoices, VAT, accounting and payroll.')</p>
                    <ul class="mt-10 space-y-4 text-slate-300">
                        @foreach ([
                            ['smartphone', 'M-Pesa at the till and on invoices'],
                            ['receipt', 'KRA PINs and VAT on every document'],
                            ['scale', 'Double-entry books that always balance'],
                            ['shield-check', 'A private database for every business'],
                        ] as [$icon, $text])
                            <li class="flex items-center gap-3">
                                <span class="grid h-9 w-9 place-items-center rounded-lg bg-white/5 text-brand-300 ring-1 ring-white/10"><i data-lucide="{{ $icon }}" class="h-4 w-4"></i></span>
                                {{ $text }}
                            </li>
                        @endforeach
                    </ul>
                </div>

                <p class="text-sm text-slate-500">&copy; {{ date('Y') }} Vecna ERP · <a href="mailto:{{ config('vecna.support_email') }}" class="hover:text-slate-300">{{ config('vecna.support_email') }}</a></p>
            </div>
        </aside>

        {{-- Form area --}}
        <main class="relative flex min-h-screen flex-col bg-[#05070d] lg:col-span-7 xl:col-span-7">
            <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_top_right,_rgba(59,130,246,0.12),_transparent_55%)]"></div>

            <header class="relative flex items-center justify-between px-6 py-6 sm:px-10">
                <a href="{{ url('/') }}" class="flex items-center gap-2 lg:invisible">
                    <span class="grid h-9 w-9 place-items-center rounded-xl bg-gradient-to-br from-brand-500 to-violet-600 font-display font-bold">V</span>
                    <span class="font-display text-lg font-bold tracking-[0.18em]">VECNA</span>
                </a>
                <div class="flex items-center gap-2 text-sm">
                    @yield('header-action')
                </div>
            </header>

            <div class="relative flex flex-1 items-center justify-center px-6 pb-12 sm:px-10">
                <div class="w-full @yield('width', 'max-w-md')">
                    @if (session('status'))
                        <div class="mb-6 flex gap-3 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">
                            <i data-lucide="check-circle-2" class="mt-0.5 h-4 w-4 shrink-0"></i> {{ session('status') }}
                        </div>
                    @endif

                    @yield('content')
                </div>
            </div>
        </main>
    </div>

    <script>
        // Show/hide password, and a busy state on submit so slow actions never look frozen.
        document.querySelectorAll('[data-toggle-password]').forEach((button) => {
            button.addEventListener('click', () => {
                const input = document.getElementById(button.dataset.togglePassword);
                input.type = input.type === 'password' ? 'text' : 'password';
                button.setAttribute('aria-pressed', input.type === 'text');
            });
        });

        document.querySelectorAll('form[data-busy]').forEach((form) => {
            form.addEventListener('submit', () => {
                const button = form.querySelector('[type=submit]');
                if (!button) return;
                button.disabled = true;
                button.querySelector('[data-label]')?.classList.add('hidden');
                button.querySelector('[data-busy-label]')?.classList.replace('hidden', 'flex');
            });
        });
    </script>
</body>
</html>
