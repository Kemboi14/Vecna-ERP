<?php

use Illuminate\Database\Migrations\Migration;
use Modules\Finance\Support\ChartOfAccounts;

/**
 * Adds accounts introduced after go-live (tax, credit losses, assets, FX, finance costs) to
 * existing workspaces. install() only inserts missing accounts, so this is safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        ChartOfAccounts::install();
    }

    public function down(): void
    {
        //
    }
};
