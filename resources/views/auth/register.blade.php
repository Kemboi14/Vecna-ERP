@extends('layouts.public')

@section('title', 'Start your free trial · Vecna ERP')
@section('aside-title', 'Your business, ready in a minute.')
@section('aside-text', 'Free for ' . config('vecna.trial_days') . ' days. No card needed. Your chart of accounts, VAT setup and roles are created for you.')
@section('width', 'max-w-2xl')

@section('header-action')
    <span class="hidden text-slate-400 sm:inline">Already have a workspace?</span>
    <a href="{{ route('login') }}" class="rounded-lg border border-white/15 px-4 py-2 font-medium text-white transition hover:bg-white/10">Sign in</a>
@endsection

@section('content')
@php
    $input = 'block w-full rounded-xl border-white/10 bg-white/[0.04] px-4 py-3 text-white placeholder-slate-500 shadow-sm transition focus:border-brand-500 focus:bg-white/[0.06] focus:ring-brand-500';
    $label = 'mb-2 block text-sm font-medium text-slate-200';
    $error = 'mt-2 text-sm text-red-300';
    $suffix = config('tenancy.tenant_domain_suffix');
    $chosen = old('plan', $selectedPlan);
@endphp
<div class="reveal">
    <h1 class="font-display text-3xl font-bold sm:text-4xl">Create your workspace</h1>
    <p class="mt-2 text-slate-400">Takes about a minute. You can change everything later in settings.</p>

    @if ($errors->any())
        <div class="mt-8 flex gap-3 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-200" role="alert">
            <i data-lucide="alert-circle" class="mt-0.5 h-4 w-4 shrink-0"></i>
            <span>Please fix the highlighted fields below.</span>
        </div>
    @endif

    <form method="POST" action="{{ route('register.store') }}" class="mt-10 space-y-10" data-busy>
        @csrf

        {{-- Business --}}
        <fieldset>
            <legend class="flex items-center gap-3 font-display text-lg font-semibold">
                <span class="grid h-7 w-7 place-items-center rounded-full bg-brand-600 text-sm">1</span> Your business
            </legend>
            <div class="mt-5 grid gap-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="company_name" class="{{ $label }}">Business name</label>
                    <input id="company_name" name="company_name" value="{{ old('company_name') }}" required maxlength="150" class="{{ $input }}" placeholder="Mama Mboga Supplies Ltd" autofocus>
                    @error('company_name')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>

                <div class="sm:col-span-2">
                    <label for="slug" class="{{ $label }}">Workspace address</label>
                    <div class="flex">
                        <span class="inline-flex items-center rounded-l-xl border border-r-0 border-white/10 bg-white/10 px-3 text-sm text-slate-400">https://</span>
                        <input id="slug" name="slug" value="{{ old('slug') }}" maxlength="40" pattern="[a-z0-9]+(-[a-z0-9]+)*" class="{{ $input }} rounded-none" placeholder="mamamboga" autocomplete="off">
                        <span class="inline-flex items-center rounded-r-xl border border-l-0 border-white/10 bg-white/10 px-3 text-sm text-slate-400">.{{ $suffix }}</span>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">Lowercase letters, numbers and dashes. This is where your team signs in.</p>
                    @error('slug')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="industry" class="{{ $label }}">Industry <span class="font-normal text-slate-500">(optional)</span></label>
                    <select id="industry" name="industry" class="{{ $input }}">
                        <option value="" class="bg-slate-900">Select…</option>
                        @foreach (['Retail shop', 'Supermarket / minimart', 'Wholesale & distribution', 'Hardware', 'Pharmacy', 'Restaurant & hospitality', 'Professional services', 'Manufacturing', 'Agriculture', 'Other'] as $industry)
                            <option value="{{ $industry }}" @selected(old('industry') === $industry) class="bg-slate-900">{{ $industry }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="phone" class="{{ $label }}">Business phone</label>
                    <input id="phone" name="phone" value="{{ old('phone') }}" required maxlength="20" autocomplete="tel" class="{{ $input }}" placeholder="0712 345 678">
                    @error('phone')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
            </div>
        </fieldset>

        {{-- Owner account --}}
        <fieldset>
            <legend class="flex items-center gap-3 font-display text-lg font-semibold">
                <span class="grid h-7 w-7 place-items-center rounded-full bg-brand-600 text-sm">2</span> Your account
            </legend>
            <div class="mt-5 grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="name" class="{{ $label }}">Full name</label>
                    <input id="name" name="name" value="{{ old('name') }}" required maxlength="150" autocomplete="name" class="{{ $input }}">
                    @error('name')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="email" class="{{ $label }}">Work e-mail</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required maxlength="190" autocomplete="email" class="{{ $input }}" placeholder="you@business.co.ke">
                    @error('email')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password" class="{{ $label }}">Password</label>
                    <div class="relative">
                        <input id="password" type="password" name="password" required autocomplete="new-password" class="{{ $input }} pr-12">
                        <button type="button" data-toggle-password="password" class="absolute inset-y-0 right-0 grid w-12 place-items-center text-slate-400 hover:text-white" aria-label="Show password"><i data-lucide="eye" class="h-5 w-5"></i></button>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">At least 8 characters, with letters and numbers.</p>
                    @error('password')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password_confirmation" class="{{ $label }}">Confirm password</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" class="{{ $input }}">
                </div>
            </div>
        </fieldset>

        {{-- Plan --}}
        <fieldset>
            <legend class="flex items-center gap-3 font-display text-lg font-semibold">
                <span class="grid h-7 w-7 place-items-center rounded-full bg-brand-600 text-sm">3</span> Choose a plan
                <span class="text-sm font-normal text-slate-500">· free for {{ config('vecna.trial_days') }} days</span>
            </legend>
            <div class="mt-5 grid gap-4 sm:grid-cols-3">
                @foreach ($plans as $plan)
                    <label class="relative cursor-pointer">
                        <input type="radio" name="plan" value="{{ $plan->slug }}" class="peer sr-only" @checked($chosen === $plan->slug)>
                        <span class="glass flex h-full flex-col rounded-2xl p-5 transition peer-checked:border-brand-500 peer-checked:bg-brand-600/15 peer-checked:ring-2 peer-checked:ring-brand-500 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-400 hover:border-white/20">
                            <span class="flex items-center justify-between">
                                <span class="font-semibold">{{ $plan->name }}</span>
                                @if ($plan->is_featured)<span class="rounded-full bg-brand-600 px-2 py-0.5 text-[10px] font-bold uppercase">Popular</span>@endif
                            </span>
                            <span class="mt-2 font-display text-2xl font-bold">KES {{ number_format((float) $plan->price) }}<span class="text-sm font-normal text-slate-400">/mo</span></span>
                            <span class="mt-2 text-xs leading-relaxed text-slate-400">{{ $plan->description }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="space-y-6">
            <label class="flex items-start gap-3 text-sm text-slate-300">
                <input type="checkbox" name="terms" value="1" required @checked(old('terms')) class="mt-0.5 h-4 w-4 rounded border-white/20 bg-white/5 text-brand-600 focus:ring-brand-500">
                <span>I agree to the terms of service and consent to Vecna processing my business data under the Kenya Data Protection Act, 2019.</span>
            </label>
            @error('terms')<p class="{{ $error }}">{{ $message }}</p>@enderror

            <button type="submit" class="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 py-4 text-base font-semibold text-white shadow-lg shadow-brand-600/30 transition hover:bg-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-400 disabled:cursor-wait disabled:opacity-80">
                <span data-label class="flex items-center gap-2">Create my workspace <i data-lucide="arrow-right" class="h-5 w-5"></i></span>
                <span data-busy-label class="hidden items-center gap-2"><svg class="h-5 w-5 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-opacity=".25" stroke-width="4"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></svg> Setting up your books, VAT and roles…</span>
            </button>
        </div>
    </form>
</div>

<script>
    // Suggest a workspace address from the business name until the user edits it.
    (() => {
        const name = document.getElementById('company_name');
        const slug = document.getElementById('slug');
        let edited = slug.value !== '';

        const toSlug = (value) => value.toLowerCase()
            .replace(/\b(ltd|limited|enterprises?|co|company)\b/g, '')
            .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40);

        name.addEventListener('input', () => { if (!edited) slug.value = toSlug(name.value); });
        slug.addEventListener('input', () => { edited = slug.value !== ''; slug.value = slug.value.toLowerCase().replace(/[^a-z0-9-]/g, ''); });
    })();
</script>
@endsection
