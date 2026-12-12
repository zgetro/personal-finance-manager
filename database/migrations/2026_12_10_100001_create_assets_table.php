<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('category');
            $table->string('subtype')->nullable();
            $table->string('scope')->default('family');
            $table->string('status')->default('active');
            $table->text('description')->nullable();
            $table->date('acquisition_date')->nullable();
            $table->unsignedSmallInteger('purchase_year')->nullable();
            $table->string('seller')->nullable();
            $table->bigInteger('purchase_price_minor')->default(0);
            $table->bigInteger('acquisition_costs_minor')->default(0);
            $table->char('currency_code', 3);
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['household_id', 'scope']);
            $table->index(['household_id', 'category']);
            $table->index(['household_id', 'status']);
            $table->index(['household_id', 'acquisition_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};
