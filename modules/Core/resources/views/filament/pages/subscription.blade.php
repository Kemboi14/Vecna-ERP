@php
    $status = $tenant->subscription_status ?? 'active';
    $statusColors = ['active' => 'success', 'trialing' => 'info', 'past_due' => 'warning', 'suspended' => 'danger', 'canceled' => 'gray'];
@endphp
<x-filament-panels::page>
    @if (! $tenant->isWritable())
        <div class="rounded-xl border border-danger-300 bg-danger-50 p-4 text-sm text-danger-800 dark:border-danger-700 dark:bg-danger-950 dark:text-danger-200">
            <strong>Your workspace is read-only.</strong> {{ $tenant->readOnlyReason() }}
            You can still view and export all your records.
        </div>
    @endif

    <div class="grid gap-6 md:grid-cols-3">
        <x-filament::section>
            <x-slot name="heading">Current plan</x-slot>
            <div class="text-2xl font-semibold">{{ $plan?->name ?? 'No plan' }}</div>
            @if ($plan)
                <div class="mt-1 text-sm text-gray-500">KES {{ number_format((float) $plan->price, 0) }} per month</div>
            @endif
            <div class="mt-3">
                <x-filament::badge :color="$statusColors[$status] ?? 'gray'">
                    {{ \Modules\Core\Models\Tenant::STATUSES[$status] ?? ucfirst($status) }}
                </x-filament::badge>
            </div>
            <dl class="mt-4 space-y-1 text-sm">
                @if ($status === 'trialing' && $tenant->trial_ends_at)
                    <div class="flex justify-between"><dt class="text-gray-500">Trial ends</dt><dd>{{ $tenant->trial_ends_at->format('d M Y') }}</dd></div>
                @endif
                @if ($tenant->current_period_ends_at)
                    <div class="flex justify-between"><dt class="text-gray-500">Paid until</dt><dd>{{ $tenant->current_period_ends_at->format('d M Y') }}</dd></div>
                @endif
                @if ($tenant->grace_ends_at)
                    <div class="flex justify-between"><dt class="text-gray-500">Grace period ends</dt><dd>{{ $tenant->grace_ends_at->format('d M Y') }}</dd></div>
                @endif
            </dl>
        </x-filament::section>

        <x-filament::section class="md:col-span-2">
            <x-slot name="heading">Usage</x-slot>
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach ($usage as $key => $row)
                    @php $limit = $row['limit']; $unlimited = $limit === null || $limit < 0; @endphp
                    <div>
                        <div class="text-sm text-gray-500">{{ $limitLabels[$key] ?? $key }}</div>
                        <div class="text-lg font-semibold">{{ $row['used'] }} <span class="text-sm font-normal text-gray-500">/ {{ $unlimited ? 'Unlimited' : $limit }}</span></div>
                        @unless ($unlimited || $limit === 0)
                            <div class="mt-1 h-2 rounded bg-gray-200 dark:bg-gray-700">
                                <div class="h-2 rounded {{ $row['used'] >= $limit ? 'bg-danger-500' : 'bg-primary-500' }}" style="width: {{ min(100, round($row['used'] / max(1, $limit) * 100)) }}%"></div>
                            </div>
                        @endunless
                    </div>
                @endforeach
            </div>
            <div class="mt-4 text-sm text-gray-500">
                Modules included: {{ collect($plan?->modules() ?? [])->map(fn ($m) => config("vecna.modules.$m", $m))->join(', ') ?: '—' }}
            </div>
        </x-filament::section>
    </div>

    <x-filament::section>
        <x-slot name="heading">Plans</x-slot>
        <div class="grid gap-4 md:grid-cols-3">
            @foreach ($plans as $option)
                <div @class(['rounded-xl border p-4', 'border-primary-500 ring-1 ring-primary-500' => $option->id === $plan?->id, 'border-gray-200 dark:border-gray-700' => $option->id !== $plan?->id])>
                    <div class="flex items-center justify-between">
                        <div class="font-semibold">{{ $option->name }}</div>
                        @if ($option->id === $plan?->id)<x-filament::badge>Current</x-filament::badge>@endif
                    </div>
                    <div class="mt-1 text-xl font-bold">KES {{ number_format((float) $option->price, 0) }}<span class="text-sm font-normal text-gray-500"> / month</span></div>
                    <p class="mt-2 text-sm text-gray-500">{{ $option->description }}</p>
                    <ul class="mt-3 space-y-1 text-sm">
                        @foreach ($option->highlights ?? [] as $highlight)
                            <li class="flex gap-2"><x-heroicon-m-check class="h-5 w-5 text-success-500" /> {{ $highlight }}</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Payment history</x-slot>
        @if ($payments->isEmpty())
            <p class="text-sm text-gray-500">No payments yet.</p>
        @else
            <table class="w-full text-left text-sm">
                <thead><tr class="text-gray-500"><th class="py-2">Date</th><th>Method</th><th>Reference</th><th class="text-right">Amount</th><th>Status</th></tr></thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($payments as $payment)
                        <tr>
                            <td class="py-2">{{ $payment->created_at->format('d M Y H:i') }}</td>
                            <td>{{ $payment->provider === 'mpesa' ? 'M-Pesa' : 'Card' }}</td>
                            <td>{{ $payment->receipt_number ?? '—' }}</td>
                            <td class="text-right">{{ $payment->currency }} {{ number_format((float) $payment->amount, 2) }}</td>
                            <td><x-filament::badge :color="match($payment->status) { 'succeeded' => 'success', 'failed' => 'danger', default => 'warning' }">{{ ucfirst($payment->status) }}</x-filament::badge></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
</x-filament-panels::page>
