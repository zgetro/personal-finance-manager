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
        Schema::create('investment_valuations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_asset_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('value_minor');
            $table->date('valued_on');
            $table->string('source')->nullable();
            $table->timestamps();

            $table->index(['investment_asset_id', 'valued_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('investment_valuations');
    }
};
