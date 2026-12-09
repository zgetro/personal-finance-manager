<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_task_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('task');
            $table->string('policy_version');
            $table->string('data_class');
            $table->boolean('allow_hosted')->default(false);
            $table->boolean('allow_transaction_detail')->default(false);
            $table->json('allowed_fields');
            $table->boolean('is_enabled')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['household_id', 'task']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_task_policies');
    }
};
