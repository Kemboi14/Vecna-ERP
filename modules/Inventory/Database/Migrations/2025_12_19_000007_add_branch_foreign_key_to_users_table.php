<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return; // SQLite cannot add foreign keys to existing tables; integrity is enforced in the app.
        }

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('locations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropForeign(['branch_id']));
    }
};
