<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Superseded. This table belongs to the tenant database and is created by the
 * Sales / Purchasing module migrations (see config/tenancy.php "migration_paths").
 * Creating it in the central database was a bug. Kept as a no-op so existing
 * migration histories stay consistent; this file can be deleted.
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
