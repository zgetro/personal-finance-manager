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
        Schema::create('investment_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('symbol')->nullable();
            $table->string('asset_type')->default('stock');
            $table->char('currency_code', 3);
            $table->decimal('quantity', 20, 8)->default(0);
            $table->bigInteger('avg_cost_minor')->default(0);
            $table->bigInteger('current_value_minor')->default(0);
            $table->string('valuation_source')->nullable();
            $table->timestamp('valued_at')->nullable();
            $table->timestamps();

            $table->index(['household_id', 'asset_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('investment_assets');
    }
};
