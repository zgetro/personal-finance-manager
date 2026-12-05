<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('api_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->string('plugin_key');
            $table->string('dependency_key');
            $table->string('method', 10)->default('GET');
            $table->string('endpoint');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->boolean('success')->default(false);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('api_key_fingerprint', 24)->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['plugin_key', 'created_at']);
            $table->index(['dependency_key', 'created_at']);
            $table->index('success');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_usage_logs');
    }
};
