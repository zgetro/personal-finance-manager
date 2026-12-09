<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_provider_id')->constrained('ai_providers')->restrictOnDelete();
            $table->string('name');
            $table->string('base_url')->nullable();
            $table->text('api_key')->nullable();
            $table->string('organisation')->nullable();
            $table->string('default_model')->nullable();
            $table->unsignedSmallInteger('timeout_seconds')->default(30);
            $table->unsignedTinyInteger('max_retries')->default(1);
            $table->json('capabilities')->nullable();
            $table->boolean('is_local')->default(false);
            $table->string('status')->default('not_configured');
            $table->boolean('is_enabled')->default(false);
            $table->timestamp('last_tested_at')->nullable();
            $table->timestamp('secret_rotated_at')->nullable();
            $table->timestamp('unlinked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['household_id', 'status']);
            $table->index(['household_id', 'is_enabled']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_connections');
    }
};
