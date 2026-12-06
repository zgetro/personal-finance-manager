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
        Schema::create('deposit_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_asset_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('deposit_kind', 20)->default('fixed');
            $table->bigInteger('principal_minor')->default(0);
            $table->unsignedInteger('interest_rate_bps')->default(0);
            $table->string('compounding', 20)->nullable();
            $table->date('start_date')->nullable();
            $table->date('maturity_date')->nullable();
            $table->string('payout_frequency', 20)->default('cumulative');
            $table->bigInteger('installment_minor')->nullable();
            $table->timestamps();

            $table->index(['deposit_kind', 'maturity_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deposit_details');
    }
};
