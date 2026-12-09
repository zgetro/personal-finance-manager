<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_rule_test_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_rule_candidate_id')->constrained('ai_rule_candidates')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('sample_count')->default(0);
            $table->unsignedInteger('matched_count')->default(0);
            $table->boolean('passed')->default(false);
            $table->json('result')->nullable();
            $table->timestamp('ran_at');
            $table->timestamps();

            $table->index(['ai_rule_candidate_id', 'ran_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_rule_test_runs');
    }
};
