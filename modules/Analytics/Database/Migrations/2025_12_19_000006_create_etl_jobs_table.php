<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('etl_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('job_type'); // extract, transform, load
            $table->string('source_table');
            $table->string('target_table');
            $table->json('configuration'); // ETL configuration
            $table->string('schedule')->nullable(); // Cron expression
            $table->enum('status', ['active', 'inactive', 'failed'])->default('active');
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('next_run_at')->nullable();
            $table->integer('run_duration')->nullable(); // Duration in seconds
            $table->json('last_error')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            
            $table->index(['status', 'next_run_at']);
            $table->index(['job_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('etl_jobs');
    }
};
