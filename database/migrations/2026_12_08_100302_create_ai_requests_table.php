<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('task');
            $table->foreignId('ai_connection_id')->nullable()->constrained('ai_connections')->nullOnDelete();
            $table->foreignId('ai_model_id')->nullable()->constrained('ai_models')->nullOnDelete();
            $table->string('requested_provider')->nullable();
            $table->string('requested_model')->nullable();
            $table->string('actual_provider')->nullable();
            $table->string('actual_model')->nullable();
            $table->string('status');
            $table->string('error_category')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('policy_version')->nullable();
            $table->string('policy_decision')->nullable();
            $table->string('payload_fingerprint', 64)->nullable();
            $table->boolean('fallback_used')->default(false);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['household_id', 'task']);
            $table->index(['household_id', 'status']);
            $table->index(['household_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_requests');
    }
};
