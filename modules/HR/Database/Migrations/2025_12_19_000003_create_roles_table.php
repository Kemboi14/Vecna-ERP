<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Obsolete: replaced by the database-per-tenant HR schema in 2025_12_19_3000xx_* migrations (old file used shared-schema tenant_id columns and a roles table that collided with spatie/permission; job titles replace it). Safe to delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Intentionally empty.
    }

    public function down(): void
    {
        // Intentionally empty.
    }
};
