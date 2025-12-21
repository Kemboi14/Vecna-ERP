<?php

namespace Modules\CRM\Services;

use Modules\CRM\Models\Customer;
use Modules\CRM\Models\SubscriptionPayment;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SubscriptionService
{
    /**
     * Subscription plan pricing (monthly)
     */
    const PLAN_PRICING = [
        'bronze' => 1000,  // KES 1,000/month
        'silver' => 3000,  // KES 3,000/month
        'gold' => 10000,   // KES 10,000/month
    ];

    /**
     * Plan features
     */
    const PLAN_FEATURES = [
        'bronze' => [
            'max_transactions_per_month' => 100,
            'max_products' => 50,
            'max_users' => 1,
            'inventory_management' => true,
            'basic_reports' => true,
            'email_support' => true,
            'advanced_analytics' => false,
            'api_access' => false,
            'mobile_app' => false,
            'multi_location' => false,
        ],
        'silver' => [
            'max_transactions_per_month' => 500,
            'max_products' => 200,
            'max_users' => 3,
            'inventory_management' => true,
            'basic_reports' => true,
            'advanced_analytics' => true,
            'email_support' => true,
            'phone_support' => true,
            'api_access' => false,
            'mobile_app' => true,
            'multi_location' => true,
        ],
        'gold' => [
            'max_transactions_per_month' => -1, // Unlimited
            'max_products' => -1, // Unlimited
            'max_users' => -1, // Unlimited
            'inventory_management' => true,
            'basic_reports' => true,
            'advanced_analytics' => true,
            'email_support' => true,
            'phone_support' => true,
            'priority_support' => true,
            'api_access' => true,
            'mobile_app' => true,
            'multi_location' => true,
            'custom_integrations' => true,
            'dedicated_account_manager' => true,
        ],
    ];

    /**
     * Create or update customer subscription
     */
    public function subscribe(Customer $customer, string $plan, string $frequency = 'monthly'): Customer
    {
        if (!in_array($plan, ['bronze', 'silver', 'gold'])) {
            throw new \Exception('Invalid subscription plan');
        }

        if (!in_array($frequency, ['monthly', 'quarterly', 'annually'])) {
            throw new \Exception('Invalid subscription frequency');
        }

        $amount = $this->calculateSubscriptionAmount($plan, $frequency);
        $startDate = now();
        $endDate = $this->calculateEndDate($startDate, $frequency);
        $nextDueDate = $endDate;

        DB::transaction(function () use ($customer, $plan, $frequency, $amount, $startDate, $endDate, $nextDueDate) {
            $customer->update([
                'subscription_plan' => $plan,
                'subscription_status' => 'active',
                'subscription_amount' => $amount,
                'subscription_frequency' => $frequency,
                'subscription_start_date' => $startDate,
                'subscription_end_date' => $endDate,
                'next_payment_due' => $nextDueDate,
                'suspended_at' => null,
                'suspension_reason' => null,
            ]);

            // Create initial payment record
            SubscriptionPayment::create([
                'customer_id' => $customer->id,
                'amount' => $amount,
                'payment_method' => 'pending',
                'payment_status' => 'pending',
                'due_date' => now(),
                'period_start' => $startDate,
                'period_end' => $endDate,
                'subscription_plan' => $plan,
                'notes' => 'Initial subscription setup',
            ]);
        });

        return $customer->fresh();
    }

    /**
     * Process subscription payment
     */
    public function processPayment(
        Customer $customer, 
        float $amount, 
        string $paymentMethod, 
        string $transactionReference = null
    ): SubscriptionPayment {
        if ($customer->subscription_status === 'cancelled') {
            throw new \Exception('Cannot process payment for cancelled subscription');
        }

        $payment = DB::transaction(function () use ($customer, $amount, $paymentMethod, $transactionReference) {
            // Find pending payment or create new one
            $pendingPayment = SubscriptionPayment::where('customer_id', $customer->id)
                ->where('payment_status', 'pending')
                ->first();

            if ($pendingPayment) {
                $pendingPayment->update([
                    'payment_method' => $paymentMethod,
                    'payment_status' => 'paid',
                    'payment_date' => now(),
                    'transaction_reference' => $transactionReference,
                    'processed_by' => auth()->id(),
                ]);

                $payment = $pendingPayment;
            } else {
                // Create new payment
                $payment = SubscriptionPayment::create([
                    'customer_id' => $customer->id,
                    'amount' => $amount,
                    'payment_method' => $paymentMethod,
                    'payment_status' => 'paid',
                    'payment_date' => now(),
                    'transaction_reference' => $transactionReference,
                    'due_date' => $customer->next_payment_due ?? now(),
                    'period_start' => $customer->subscription_end_date ?? now(),
                    'period_end' => $this->calculateEndDate(
                        $customer->subscription_end_date ?? now(), 
                        $customer->subscription_frequency
                    ),
                    'subscription_plan' => $customer->subscription_plan,
                    'processed_by' => auth()->id(),
                ]);
            }

            // Update customer subscription dates
            $newEndDate = $this->calculateEndDate(
                $customer->subscription_end_date ?? now(), 
                $customer->subscription_frequency
            );

            $customer->update([
                'subscription_status' => 'active',
                'subscription_end_date' => $newEndDate,
                'next_payment_due' => $newEndDate,
                'suspended_at' => null,
                'suspension_reason' => null,
            ]);

            return $payment;
        });

        return $payment;
    }

    /**
     * Suspend customer for non-payment
     */
    public function suspend(Customer $customer, string $reason = 'Payment overdue'): Customer
    {
        $customer->update([
            'subscription_status' => 'suspended',
            'suspended_at' => now(),
            'suspension_reason' => $reason,
        ]);

        return $customer->fresh();
    }

    /**
     * Check and suspend overdue customers (run via scheduled job)
     */
    public function suspendOverdueCustomers(): int
    {
        $overdueCustomers = Customer::where('subscription_status', 'active')
            ->whereNotNull('next_payment_due')
            ->whereRaw('DATE_ADD(next_payment_due, INTERVAL payment_grace_days DAY) < ?', [now()])
            ->get();

        $count = 0;

        foreach ($overdueCustomers as $customer) {
            $this->suspend($customer, 'Payment overdue by ' . now()->diffInDays($customer->next_payment_due) . ' days');
            $count++;
        }

        return $count;
    }

    /**
     * Reactivate suspended customer
     */
    public function reactivate(Customer $customer): Customer
    {
        if ($customer->subscription_status !== 'suspended') {
            throw new \Exception('Customer is not suspended');
        }

        $customer->update([
            'subscription_status' => 'active',
            'suspended_at' => null,
            'suspension_reason' => null,
        ]);

        return $customer->fresh();
    }

    /**
     * Cancel subscription
     */
    public function cancel(Customer $customer, string $reason = null): Customer
    {
        $customer->update([
            'subscription_status' => 'cancelled',
            'suspension_reason' => $reason,
        ]);

        return $customer->fresh();
    }

    /**
     * Calculate subscription amount based on frequency
     */
    protected function calculateSubscriptionAmount(string $plan, string $frequency): float
    {
        $monthlyPrice = self::PLAN_PRICING[$plan];

        return match($frequency) {
            'monthly' => $monthlyPrice,
            'quarterly' => $monthlyPrice * 3 * 0.95, // 5% discount
            'annually' => $monthlyPrice * 12 * 0.90, // 10% discount
            default => $monthlyPrice,
        };
    }

    /**
     * Calculate end date based on frequency
     */
    protected function calculateEndDate(Carbon $startDate, string $frequency): Carbon
    {
        return match($frequency) {
            'monthly' => $startDate->copy()->addMonth(),
            'quarterly' => $startDate->copy()->addMonths(3),
            'annually' => $startDate->copy()->addYear(),
            default => $startDate->copy()->addMonth(),
        };
    }

    /**
     * Check if customer has access to feature
     */
    public function hasFeatureAccess(Customer $customer, string $feature): bool
    {
        if ($customer->subscription_status !== 'active') {
            return false;
        }

        $plan = $customer->subscription_plan;
        if (!isset(self::PLAN_FEATURES[$plan])) {
            return false;
        }

        return self::PLAN_FEATURES[$plan][$feature] ?? false;
    }

    /**
     * Get plan features
     */
    public function getPlanFeatures(string $plan): array
    {
        return self::PLAN_FEATURES[$plan] ?? [];
    }

    /**
     * Upgrade/downgrade plan
     */
    public function changePlan(Customer $customer, string $newPlan): Customer
    {
        if (!in_array($newPlan, ['bronze', 'silver', 'gold'])) {
            throw new \Exception('Invalid subscription plan');
        }

        $newAmount = $this->calculateSubscriptionAmount($newPlan, $customer->subscription_frequency);

        $customer->update([
            'subscription_plan' => $newPlan,
            'subscription_amount' => $newAmount,
        ]);

        // Create payment record for plan change
        SubscriptionPayment::create([
            'customer_id' => $customer->id,
            'amount' => 0, // Prorated amount would be calculated here
            'payment_method' => 'adjustment',
            'payment_status' => 'paid',
            'payment_date' => now(),
            'due_date' => now(),
            'period_start' => now(),
            'period_end' => $customer->subscription_end_date,
            'subscription_plan' => $newPlan,
            'notes' => 'Plan changed from ' . $customer->subscription_plan . ' to ' . $newPlan,
            'processed_by' => auth()->id(),
        ]);

        return $customer->fresh();
    }
}
