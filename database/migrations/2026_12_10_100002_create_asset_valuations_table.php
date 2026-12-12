<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_valuations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('value_minor');
            $table->char('currency_code', 3);
            $table->date('effective_date');
            $table->string('method')->default('manual_market_estimate');
            $table->string('source')->nullable();
            $table->string('confidence')->nullable();
            $table->string('status')->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['asset_id', 'status', 'effective_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_valuations');
    }
};
