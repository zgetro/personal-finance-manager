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
        Schema::create('plugins', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('version', 20)->default('1.0.0');
            $table->string('provider')->nullable();
            $table->boolean('is_third_party')->default(false);
            $table->boolean('is_enabled')->default(false);
            $table->string('status')->default('unknown');
            $table->string('status_message')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->index('is_enabled');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plugins');
    }
};
