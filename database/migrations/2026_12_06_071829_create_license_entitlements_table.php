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
        Schema::create('license_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_license_id')->constrained()->cascadeOnDelete();
            $table->string('module_key');
            $table->string('term');
            $table->timestamp('expires_at')->nullable();
            $table->string('status')->default('active');
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();

            $table->unique(['household_license_id', 'module_key']);
            $table->index(['module_key', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('license_entitlements');
    }
};
