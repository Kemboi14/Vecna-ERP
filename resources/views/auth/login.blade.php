@extends('layouts.public')

@section('title', 'Sign in · Vecna ERP')
@section('aside-title', 'Welcome back.')
@section('aside-text', 'Sign in once and we take you straight to your business.')

@section('header-action')
    <span class="hidden text-slate-400 sm:inline">New to Vecna?</span>
    <a href="{{ route('register') }}" class="rounded-lg border border-white/15 px-4 py-2 font-medium text-white transition hover:bg-white/10">Start free trial</a>
@endsection

@section('content')
@php
    $input = 'block w-full rounded-xl border-white/10 bg-white/[0.04] px-4 py-3 text-white placeholder-slate-500 shadow-sm transition focus:border-brand-500 focus:bg-white/[0.06] focus:ring-brand-500';
@endphp
<div class="reveal">
    <h1 class="font-display text-3xl font-bold sm:text-4xl">Sign in</h1>
    <p class="mt-2 text-slate-400">Use the e-mail and password for your Vecna account.</p>

    <form method="POST" action="{{ route('login.store') }}" class="mt-10 space-y-5" data-busy novalidate>
        @csrf

        @if ($errors->has('email') && ! old('workspace'))
            <div class="flex gap-3 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-200" role="alert">
                <i data-lucide="alert-circle" class="mt-0.5 h-4 w-4 shrink-0"></i> {{ $errors->first('email') }}
            </div>
        @endif

        <div>
            <label for="email" class="mb-2 block text-sm font-medium text-slate-200">E-mail address</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email" maxlength="190" class="{{ $input }}" placeholder="you@business.co.ke">
        </div>

        <div>
            <div class="mb-2 flex items-center justify-between">
                <label for="password" class="text-sm font-medium text-slate-200">Password</label>
                <a href="#help" class="text-sm text-brand-300 hover:text-brand-200">Forgot password?</a>
            </div>
            <div class="relative">
                <input id="password" type="password" name="password" required autocomplete="current-password" class="{{ $input }} pr-12">
                <button type="button" data-toggle-password="password" class="absolute inset-y-0 right-0 grid w-12 place-items-center text-slate-400 hover:text-white" aria-label="Show password">
                    <i data-lucide="eye" class="h-5 w-5"></i>
                </button>
            </div>
            @error('password')<p class="mt-2 text-sm text-red-300">{{ $message }}</p>@enderror
        </div>

        <label class="flex items-center gap-3 text-sm text-slate-300">
            <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-white/20 bg-white/5 text-brand-600 focus:ring-brand-500">
            Keep me signed in on this device
        </label>

        <button type="submit" class="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 py-3.5 font-semibold text-white shadow-lg shadow-brand-600/30 transition hover:bg-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-400 disabled:cursor-wait disabled:opacity-70">
            <span data-label class="flex items-center gap-2">Sign in <i data-lucide="arrow-right" class="h-4 w-4"></i></span>
            <span data-busy-label class="hidden items-center gap-2"><svg class="h-5 w-5 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-opacity=".25" stroke-width="4"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></svg> Signing in…</span>
        </button>
    </form>

    <div id="help" class="mt-12 space-y-4">
        <div class="flex items-center gap-4 text-xs uppercase tracking-[0.2em] text-slate-500">
            <span class="h-px flex-1 bg-white/10"></span> Other options <span class="h-px flex-1 bg-white/10"></span>
        </div>

        <details class="glass group rounded-2xl p-5" @if ($errors->has('workspace')) open @endif>
            <summary class="flex cursor-pointer list-none items-center justify-between font-medium">
                <span class="flex items-center gap-3"><i data-lucide="building-2" class="h-5 w-5 text-brand-300"></i> Go to my workspace by address</span>
                <i data-lucide="chevron-down" class="h-4 w-4 text-slate-400 transition group-open:rotate-180"></i>
            </summary>
            <form method="POST" action="{{ route('login.workspace') }}" class="mt-4 space-y-3">
                @csrf
                <div class="flex">
                    <input name="workspace" value="{{ old('workspace') }}" required maxlength="40" class="{{ $input }} rounded-r-none" placeholder="yourbusiness">
                    <span class="inline-flex items-center rounded-r-xl border border-l-0 border-white/10 bg-white/10 px-3 text-sm text-slate-300">.{{ config('tenancy.tenant_domain_suffix') }}</span>
                </div>
                @error('workspace')<p class="text-sm text-red-300">{{ $message }}</p>@enderror
                <button class="w-full rounded-xl border border-white/15 px-4 py-3 font-semibold transition hover:bg-white/10">Continue</button>
                <p class="text-xs text-slate-500">Your workspace's own sign-in page also lets you reset your password.</p>
            </form>
        </details>

        <details class="glass group rounded-2xl p-5">
            <summary class="flex cursor-pointer list-none items-center justify-between font-medium">
                <span class="flex items-center gap-3"><i data-lucide="mail" class="h-5 w-5 text-brand-300"></i> E-mail me my workspace links</span>
                <i data-lucide="chevron-down" class="h-4 w-4 text-slate-400 transition group-open:rotate-180"></i>
            </summary>
            <form method="POST" action="{{ route('login.email') }}" class="mt-4 space-y-3">
                @csrf
                <input type="email" name="email" required maxlength="190" autocomplete="email" class="{{ $input }}" placeholder="you@business.co.ke">
                <button class="w-full rounded-xl border border-white/15 px-4 py-3 font-semibold transition hover:bg-white/10">Send links</button>
            </form>
        </details>
    </div>
</div>
@endsection
