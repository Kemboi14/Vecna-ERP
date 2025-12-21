<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Tenant;
use App\Services\SaasBillingService;
use Illuminate\Support\Facades\Log;

class GenerateMonthlyInvoices extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'saas:generate-invoices';

    /**
     * The console command description.
     */
    protected $description = 'Generate monthly invoices for active subscriptions';

    /**
     * Execute the console command.
     */
    public function handle(SaasBillingService $billingService): int
    {
        $this->info('Generating monthly invoices...');

        try {
            // Find tenants whose next payment is due
            $tenants = Tenant::where('subscription_status', 'active')
                ->whereNotNull('next_payment_due')
                ->whereDate('next_payment_due', '<=', now())
                ->get();

            $count = 0;

            foreach ($tenants as $tenant) {
                $this->info("Generating invoice for tenant: {$tenant->business_name}");

                $periodStart = $tenant->subscription_end_date ?? now();
                $periodEnd = match($tenant->subscription_frequency) {
                    'quarterly' => $periodStart->copy()->addMonths(3),
                    'annually' => $periodStart->copy()->addYear(),
                    default => $periodStart->copy()->addMonth(),
                };

                $invoice = $billingService->generateInvoice(
                    $tenant,
                    $periodStart,
                    $periodEnd,
                    $tenant->subscription_plan,
                    $tenant->subscription_frequency
                );

                $count++;
                $this->info("Invoice {$invoice->invoice_number} generated for KES " . number_format($invoice->amount, 2));
            }

            $this->info("Generated {$count} invoice(s).");
            Log::info("Auto-generated {$count} monthly invoice(s)");

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $this->error('Failed to generate invoices: ' . $e->getMessage());
            Log::error('Failed to generate monthly invoices', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return Command::FAILURE;
        }
    }
}
