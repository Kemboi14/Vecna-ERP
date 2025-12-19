<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type'); // Model class
            $table->unsignedBigInteger('entity_id'); // Model ID
            $table->string('action'); // created, updated, deleted, etc.
            $table->json('old_values')->nullable(); // Previous state
            $table->json('new_values')->nullable(); // New state
            $table->string('reference_number')->nullable(); // For financial documents
            $table->text('description')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('tenant_id')->nullable()->constrained();
            $table->timestamp('performed_at');
            
            $table->index(['entity_type', 'entity_id']);
            $table->index(['action', 'performed_at']);
            $table->index(['user_id', 'performed_at']);
            $table->index(['reference_number']);
            $table->index(['tenant_id', 'performed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
