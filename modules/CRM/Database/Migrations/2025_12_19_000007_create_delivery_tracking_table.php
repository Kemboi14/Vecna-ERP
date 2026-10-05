<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Obsolete: deliveries are recorded as goods received notes in Purchasing.
 * Kept as a no-op so existing migration history stays consistent. Safe to delete.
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
