<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_connection_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_connection_id')->constrained('ai_connections')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status');
            $table->string('error_category')->nullable();
            $table->string('model_used')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->text('safe_message');
            $table->timestamp('tested_at');
            $table->timestamps();

            $table->index(['ai_connection_id', 'tested_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_connection_tests');
    }
};
