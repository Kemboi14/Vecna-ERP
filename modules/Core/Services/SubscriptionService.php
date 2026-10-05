<?php

namespace Modules\Core\Services;

use Illuminate\Support\Facades\DB;
use Modules\Core\Models\SubscriptionPayment;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Models\Tenant;

/**
 * Central subscription lifecycle: plan changes and payment outcomes.
 */
class SubscriptionService
{
    public function assignPlan(Tenant $tenant, SubscriptionPlan $plan): void
    {
        $tenant->forceFill(['plan_id' => $plan->id])->save();
    }

    public function canUseFeature(Tenant $tenant, string $module): bool
    {
        $plan = $tenant->plan;

        return $plan !== null && $plan->is_active && $plan->includesModule($module);
    }

    public function getFeatureLimit(Tenant $tenant, string $limit): ?int
    {
        return $tenant->plan?->limit($limit);
    }

    /**
     * Apply a successful payment: activate the tenant until the end of the paid period.
     * Idempotent: a payment already marked succeeded is not applied twice.
     */
    public function paymentSucceeded(SubscriptionPayment $payment, array $attributes = []): void
    {
        DB::connection($payment->getConnectionName())->transaction(function () use ($payment, $attributes) {
            $payment = SubscriptionPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status === SubscriptionPayment::STATUS_SUCCEEDED) {
                return;
            }

            $payment->fill($attributes + ['status' => SubscriptionPayment::STATUS_SUCCEEDED, 'paid_at' => now()])->save();

            $tenant = $payment->tenant;
            $periodEnd = $payment->period_end ? $payment->period_end->endOfDay() : now()->addMonth();

            // Extend from the current period end if the tenant pays early.
            if ($tenant->current_period_ends_at && $tenant->current_period_ends_at->isFuture() && $payment->period_start) {
                $days = $payment->period_start->diffInDays($payment->period_end);
                $periodEnd = $tenant->current_period_ends_at->copy()->addDays((int) $days);
            }

            if ($payment->plan_id) {
                $tenant->plan_id = $payment->plan_id;
            }

            $tenant->forceFill(['billing_provider' => $payment->provider])->save();
            $tenant->activate($periodEnd);
        });
    }

    public function paymentFailed(SubscriptionPayment $payment, string $reason, array $attributes = []): void
    {
        if ($payment->status === SubscriptionPayment::STATUS_SUCCEEDED) {
            return;
        }

        $payment->fill($attributes + ['status' => SubscriptionPayment::STATUS_FAILED, 'failure_reason' => $reason])->save();
    }

    /**
     * Daily housekeeping: expired periods become past_due, expired grace periods become suspended.
     */
    public function enforceLifecycle(): array
    {
        $pastDue = Tenant::query()
            ->where('subscription_status', Tenant::STATUS_ACTIVE)
            ->whereNotNull('current_period_ends_at')
            ->where('current_period_ends_at', '<', now())
            ->get()
            ->each(fn (Tenant $tenant) => $tenant->markPastDue())
            ->count();

        $suspended = Tenant::query()
            ->where('subscription_status', Tenant::STATUS_PAST_DUE)
            ->whereNotNull('grace_ends_at')
            ->where('grace_ends_at', '<', now())
            ->get()
            ->each(fn (Tenant $tenant) => $tenant->suspend())
            ->count();

        return ['past_due' => $pastDue, 'suspended' => $suspended];
    }
}
