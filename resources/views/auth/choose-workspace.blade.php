@extends('layouts.public')

@section('title', 'Choose a workspace · Vecna ERP')
@section('aside-title', 'You belong to several businesses.')
@section('aside-text', 'Pick the one you want to open. You can switch at any time by signing in again.')

@section('header-action')
    <a href="{{ route('login') }}" class="rounded-lg border border-white/15 px-4 py-2 font-medium text-white transition hover:bg-white/10">Back to sign in</a>
@endsection

@section('content')
<div class="reveal">
    <h1 class="font-display text-3xl font-bold sm:text-4xl">Choose a workspace</h1>
    <p class="mt-2 text-slate-400">Signed in as <span class="text-slate-200">{{ $email }}</span>. These links work once and expire in 10 minutes.</p>

    <ul class="mt-10 space-y-3">
        @foreach ($workspaces as $workspace)
            <li>
                <a href="{{ $workspace['url'] }}" class="glass card-hover flex items-center justify-between gap-4 rounded-2xl p-5">
                    <span class="flex items-center gap-4">
                        <span class="grid h-12 w-12 place-items-center rounded-xl bg-gradient-to-br from-brand-500/30 to-violet-500/30 font-display text-lg font-bold">{{ mb_strtoupper(mb_substr($workspace['name'], 0, 1)) }}</span>
                        <span>
                            <span class="block font-semibold">{{ $workspace['name'] }}</span>
                            <span class="block text-sm text-slate-400">{{ $workspace['address'] }}</span>
                        </span>
                    </span>
                    <i data-lucide="arrow-right" class="h-5 w-5 text-slate-400"></i>
                </a>
            </li>
        @endforeach
    </ul>
</div>
@endsection
