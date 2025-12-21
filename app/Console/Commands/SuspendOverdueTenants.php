<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\SaasBillingService;
use Illuminate\Support\Facades\Log;

class SuspendOverdueTenants extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'saas:suspend-overdue-tenants';

    /**
     * The console command description.
     */
    protected $description = 'Suspend tenants whose payments are overdue (past grace period)';

    /**
     * Execute the console command.
     */
    public function handle(SaasBillingService $billingService): int
    {
        $this->info('Checking for overdue tenants...');

        try {
            $count = $billingService->suspendOverdueTenants();
            
            $this->info("Suspended {$count} tenant(s) for non-payment.");
            Log::info("Auto-suspended {$count} overdue tenant(s)");

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $this->error('Failed to suspend overdue tenants: ' . $e->getMessage());
            Log::error('Failed to suspend overdue tenants', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return Command::FAILURE;
        }
    }
}
