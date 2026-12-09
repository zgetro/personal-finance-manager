<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_task_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('task');
            $table->foreignId('ai_connection_id')->nullable()->constrained('ai_connections')->nullOnDelete();
            $table->foreignId('ai_model_id')->nullable()->constrained('ai_models')->nullOnDelete();
            $table->string('model_override')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->unsignedTinyInteger('priority')->default(0);
            $table->timestamps();

            $table->unique(['household_id', 'task', 'ai_connection_id'], 'ai_task_routes_unique');
            $table->index(['household_id', 'task', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_task_routes');
    }
};
