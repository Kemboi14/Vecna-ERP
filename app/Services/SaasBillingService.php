<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\SaasInvoice;
use App\Models\SaasPayment;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SaasBillingService
{
    /**
     * YOUR Pricing (what YOU charge business owners)
     * These are MONTHLY prices in KES
     */
    const SUBSCRIPTION_PRICING = [
        'trial' => 0,       // 14-day free trial
        'bronze' => 2999,   // KES 2,999/month - Small shops
        'silver' => 7999,   // KES 7,999/month - Medium businesses
        'gold' => 19999,    // KES 19,999/month - Large enterprises
    ];

    /**
     * Plan features - what business owners get
     */
    const PLAN_FEATURES = [
        'trial' => [
            'duration_days' => 14,
            'max_users' => 1,
            'max_locations' => 1,
            'max_products' => 50,
            'max_customers' => 100,
            'max_transactions_per_month' => 100,
            'loyalty_enabled' => true,
            'access_to_analytics' => false,
            'access_to_mobile_app' => false,
            'access_to_api' => false,
            'email_support' => true,
            'phone_support' => false,
        ],
        'bronze' => [
            'max_users' => 3,
            'max_locations' => 2,
            'max_products' => 200,
            'max_customers' => 500,
            'max_transactions_per_month' => 1000,
            'loyalty_enabled' => true,
            'access_to_analytics' => true,
            'access_to_mobile_app' => false,
            'access_to_api' => false,
            'email_support' => true,
            'phone_support' => true,
            'whatsapp_receipts' => true,
        ],
        'silver' => [
            'max_users' => 10,
            'max_locations' => 5,
            'max_products' => 1000,
            'max_customers' => 5000,
            'max_transactions_per_month' => 5000,
            'loyalty_enabled' => true,
            'access_to_analytics' => true,
            'access_to_mobile_app' => true,
            'access_to_api' => false,
            'email_support' => true,
            'phone_support' => true,
            'whatsapp_receipts' => true,
            'sms_notifications' => true,
        ],
        'gold' => [
            'max_users' => -1, // Unlimited
            'max_locations' => -1,
            'max_products' => -1,
            'max_customers' => -1,
            'max_transactions_per_month' => -1,
            'loyalty_enabled' => true,
            'access_to_analytics' => true,
            'access_to_mobile_app' => true,
            'access_to_api' => true,
            'email_support' => true,
            'phone_support' => true,
            'whatsapp_receipts' => true,
            'sms_notifications' => true,
            'priority_support' => true,
            'dedicated_account_manager' => true,
            'custom_integrations' => true,
        ],
    ];

    /**
     * Subscribe a new tenant (business owner) to a plan
     */
    public function subscribeTenant(Tenant $tenant, string $plan, string $frequency = 'monthly'): Tenant
    {
        if (!in_array($plan, ['trial', 'bronze', 'silver', 'gold'])) {
            throw new \Exception('Invalid subscription plan');
        }

        $features = self::PLAN_FEATURES[$plan];
        $amount = $this->calculateAmount($plan, $frequency);
        
        if ($plan === 'trial') {
            $startDate = now();
            $endDate = now()->addDays($features['duration_days']);
            $status = 'trial';
        } else {
            $startDate = now();
            $endDate = $this->calculateEndDate($startDate, $frequency);
            $status = 'active';
        }

        DB::transaction(function () use ($tenant, $plan, $frequency, $amount, $startDate, $endDate, $status, $features) {
            // Update tenant
            $tenant->update([
                'subscription_plan' => $plan,
                'subscription_status' => $status,
                'subscription_amount' => $amount,
                'subscription_frequency' => $frequency,
                'subscription_start_date' => $startDate,
                'subscription_end_date' => $endDate,
                'next_payment_due' => $endDate,
                'max_users' => $features['max_users'],
                'max_locations' => $features['max_locations'],
                'access_to_analytics' => $features['access_to_analytics'],
                'access_to_api' => $features['access_to_api'],
                'access_to_mobile_app' => $features['access_to_mobile_app'],
                'suspended_at' => null,
                'suspension_reason' => null,
            ]);

            // Create first invoice (if not trial)
            if ($plan !== 'trial' && $amount > 0) {
                $this->generateInvoice($tenant, $startDate, $endDate, $plan, $frequency);
            }
        });

        return $tenant->fresh();
    }

    /**
     * Generate invoice for tenant
     */
    public function generateInvoice(
        Tenant $tenant,
        Carbon $periodStart,
        Carbon $periodEnd,
        string $plan = null,
        string $frequency = null
    ): SaasInvoice {
        $plan = $plan ?? $tenant->subscription_plan;
        $frequency = $frequency ?? $tenant->subscription_frequency;
        $amount = $this->calculateAmount($plan, $frequency);

        return SaasInvoice::create([
            'tenant_id' => $tenant->id,
            'invoice_number' => SaasInvoice::generateInvoiceNumber(),
            'subscription_plan' => $plan,
            'amount' => $amount,
            'status' => 'pending',
            'invoice_date' => now(),
            'due_date' => $periodEnd,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'billing_frequency' => $frequency,
        ]);
    }

    /**
     * Process payment from tenant
     */
    public function processPayment(
        SaasInvoice $invoice,
        float $amount,
        string $paymentMethod,
        array $paymentData = []
    ): SaasPayment {
        return DB::transaction(function () use ($invoice, $amount, $paymentMethod, $paymentData) {
            $payment = SaasPayment::create([
                'saas_invoice_id' => $invoice->id,
                'tenant_id' => $invoice->tenant_id,
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'transaction_reference' => $paymentData['transaction_ref'] ?? null,
                'mpesa_receipt_number' => $paymentData['mpesa_receipt'] ?? null,
                'phone_number' => $paymentData['phone'] ?? null,
                'status' => 'completed',
                'payment_date' => now(),
                'metadata' => $paymentData,
            ]);

            // Mark payment as completed (this updates the invoice)
            $payment->markAsCompleted();

            // If invoice is paid, extend tenant subscription
            if ($invoice->fresh()->isPaid()) {
                $this->extendSubscription($invoice->tenant);
            }

            return $payment;
        });
    }

    /**
     * Extend tenant subscription after payment
     */
    protected function extendSubscription(Tenant $tenant): void
    {
        $currentEnd = $tenant->subscription_end_date ?? now();
        $newEnd = $this->calculateEndDate($currentEnd, $tenant->subscription_frequency);

        $tenant->update([
            'subscription_status' => 'active',
            'subscription_end_date' => $newEnd,
            'next_payment_due' => $newEnd,
            'suspended_at' => null,
            'suspension_reason' => null,
        ]);

        // Generate next invoice
        $this->generateInvoice($tenant, $currentEnd, $newEnd);
    }

    /**
     * Suspend tenant for non-payment
     */
    public function suspendTenant(Tenant $tenant, string $reason = 'Payment overdue'): Tenant
    {
        $tenant->update([
            'subscription_status' => 'suspended',
            'suspended_at' => now(),
            'suspension_reason' => $reason,
        ]);

        return $tenant->fresh();
    }

    /**
     * Check and suspend overdue tenants (daily cron job)
     */
    public function suspendOverdueTenants(): int
    {
        // Find tenants with overdue payments (past grace period)
        $overdueTenants = Tenant::where('subscription_status', 'active')
            ->whereNotNull('next_payment_due')
            ->whereRaw('DATE_ADD(next_payment_due, INTERVAL payment_grace_days DAY) < ?', [now()])
            ->get();

        $count = 0;

        foreach ($overdueTenants as $tenant) {
            $daysOverdue = now()->diffInDays($tenant->next_payment_due);
            $this->suspendTenant($tenant, "Payment overdue by {$daysOverdue} days. Please pay to restore access.");
            
            // Mark invoices as overdue
            SaasInvoice::where('tenant_id', $tenant->id)
                ->where('status', 'pending')
                ->each(fn($invoice) => $invoice->markAsOverdue());
            
            $count++;
        }

        return $count;
    }

    /**
     * Upgrade/downgrade tenant plan
     */
    public function changePlan(Tenant $tenant, string $newPlan): Tenant
    {
        if (!in_array($newPlan, ['bronze', 'silver', 'gold'])) {
            throw new \Exception('Invalid subscription plan');
        }

        $features = self::PLAN_FEATURES[$newPlan];
        $newAmount = $this->calculateAmount($newPlan, $tenant->subscription_frequency);

        // Calculate prorated amount (optional implementation)
        // For now, charge full amount on next billing cycle

        $tenant->update([
            'subscription_plan' => $newPlan,
            'subscription_amount' => $newAmount,
            'max_users' => $features['max_users'],
            'max_locations' => $features['max_locations'],
            'access_to_analytics' => $features['access_to_analytics'],
            'access_to_api' => $features['access_to_api'],
            'access_to_mobile_app' => $features['access_to_mobile_app'],
        ]);

        return $tenant->fresh();
    }

    /**
     * Calculate subscription amount based on plan and frequency
     */
    protected function calculateAmount(string $plan, string $frequency): float
    {
        $monthlyPrice = self::SUBSCRIPTION_PRICING[$plan];

        return match($frequency) {
            'monthly' => $monthlyPrice,
            'quarterly' => $monthlyPrice * 3 * 0.95, // 5% discount
            'annually' => $monthlyPrice * 12 * 0.85, // 15% discount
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
     * Get plan features
     */
    public function getPlanFeatures(string $plan): array
    {
        return self::PLAN_FEATURES[$plan] ?? [];
    }

    /**
     * Check if tenant has reached limit
     */
    public function hasReachedLimit(Tenant $tenant, string $limitType): bool
    {
        $features = $this->getPlanFeatures($tenant->subscription_plan);
        $limit = $features[$limitType] ?? 0;

        if ($limit === -1) {
            return false; // Unlimited
        }

        // Check current usage
        $currentUsage = match($limitType) {
            'max_users' => \App\Models\User::count(),
            'max_locations' => \Modules\Inventory\Models\Location::count(),
            'max_products' => \Modules\Inventory\Models\Product::count(),
            'max_customers' => \Modules\CRM\Models\Customer::count(),
            'max_transactions_per_month' => \Modules\POS\Models\Sale::whereMonth('created_at', now()->month)->count(),
            default => 0,
        };

        return $currentUsage >= $limit;
    }
}
