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
            $table->string('job_type');
            $table->string('source_table');
            $table->string('target_table');
            $table->json('configuration')->nullable();
            $table->string('schedule')->nullable();
            $table->string('status')->default('active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('etl_jobs');
    }
};
