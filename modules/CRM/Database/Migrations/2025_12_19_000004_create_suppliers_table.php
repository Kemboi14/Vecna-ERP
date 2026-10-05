<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Obsolete: the suppliers table is created with customers in 2025_12_19_000001.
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
