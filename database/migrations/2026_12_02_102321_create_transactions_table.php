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
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('suggested_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('import_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->date('transaction_date');
            $table->date('value_date')->nullable();
            $table->string('description');
            $table->string('merchant')->nullable();
            $table->bigInteger('amount_minor');
            $table->bigInteger('base_amount_minor')->nullable();
            $table->decimal('exchange_rate', 16, 8)->nullable();
            $table->char('currency_code', 3);
            $table->string('direction')->default('debit');
            $table->string('type')->default('expense');
            $table->string('status')->default('needs_review');
            $table->string('suggestion_source')->nullable();
            $table->unsignedTinyInteger('suggestion_confidence')->nullable();
            $table->string('external_reference')->nullable();
            $table->string('fingerprint', 40)->nullable();
            $table->text('notes')->nullable();
            $table->string('transfer_group', 40)->nullable();
            $table->foreignId('related_transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['household_id', 'transaction_date']);
            $table->index(['account_id', 'transaction_date']);
            $table->index(['household_id', 'status']);
            $table->index(['household_id', 'member_id']);
            $table->index('fingerprint');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
