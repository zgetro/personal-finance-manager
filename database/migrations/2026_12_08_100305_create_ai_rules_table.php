<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_rule_candidate_id')->nullable()->constrained('ai_rule_candidates')->nullOnDelete();
            $table->string('rule_type');
            $table->string('title');
            $table->json('condition');
            $table->json('action');
            $table->json('scope')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('status')->default('published');
            $table->string('content_hash', 64);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('previous_rule_id')->nullable()->constrained('ai_rules')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['household_id', 'status']);
            $table->index(['household_id', 'rule_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_rules');
    }
};
