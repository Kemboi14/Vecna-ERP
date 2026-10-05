<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Obsolete: lead stages are tracked on the leads table.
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
