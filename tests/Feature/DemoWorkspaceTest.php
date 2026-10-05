<?php

namespace Tests\Feature;

use Database\Seeders\DemoTenantSeeder;
use Modules\Core\Models\Tenant;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Services\FinancialReportingService;
use Modules\Inventory\Services\InventoryService;
use Modules\Finance\Services\Ledger;
use Tests\TestCase;

/** End-to-end: the demo seeder runs every module's workflow and the books must balance. */
class DemoWorkspaceTest extends TestCase
{
    public function test_demo_workspace_seeds_every_module_with_balanced_books(): void
    {
        $this->seed(DemoTenantSeeder::class);
        $tenant = Tenant::query()->findOrFail('demo');
        $this->createdTenants[] = $tenant;

        $tenant->run(function () {
            foreach (JournalEntry::query()->with('lines')->get() as $entry) {
                $this->assertTrue($entry->isBalanced(), "Entry {$entry->number} does not balance");
            }

            $trial = app(FinancialReportingService::class)->trialBalance(today()->toDateString());
            $this->assertTrue($trial['balanced']);

            $ledger = app(Ledger::class);
            $this->assertEqualsWithDelta(app(InventoryService::class)->valuation(), $ledger->account('inventory')->balance(), 0.01,
                'Stock valuation reconciles to the Inventory account.');
            $this->assertEqualsWithDelta(0.0, $ledger->account('net_salaries_payable')->balance(), 0.01, 'Payroll was paid.');
            $this->assertGreaterThan(0, $ledger->account('accounts_receivable')->balance());
            $this->assertGreaterThan(0, $ledger->account('accounts_payable')->balance());
            $this->assertGreaterThan(0, $ledger->account('vat_output')->balance());
            $this->assertGreaterThan(0, $ledger->account('bank')->balance());
            $this->assertGreaterThan(0, $ledger->account('cogs')->balance());
        });
    }
}
