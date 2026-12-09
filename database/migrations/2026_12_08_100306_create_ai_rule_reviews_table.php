<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_rule_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_rule_candidate_id')->constrained('ai_rule_candidates')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision');
            $table->text('reason')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('rule_version');
            $table->string('content_hash', 64)->nullable();
            $table->timestamp('reviewed_at');
            $table->timestamps();

            $table->index(['ai_rule_candidate_id', 'reviewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_rule_reviews');
    }
};
