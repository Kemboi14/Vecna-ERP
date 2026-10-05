<?php

use Illuminate\Database\Migrations\Migration;
use Modules\Finance\Support\ChartOfAccounts;

/**
 * Installs the standard Kenyan SME chart of accounts and default expense categories.
 * Idempotent: running it again only adds missing accounts.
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
