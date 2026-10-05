<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Superseded: customer invoices, invoice lines and receipts are owned by the Sales module
 * (modules/Sales/Database/Migrations). Two modules creating the same tables was a bug.
 * Kept as a no-op so migration histories stay consistent; this file can be deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        //
    }

    public function down(): void
    {
        //
    }
};
