<?php

use App\Enums\AccountHolderRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('account_holders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default(AccountHolderRole::Joint->value);
            $table->timestamps();

            $table->unique(['account_id', 'user_id']);
            $table->index(['user_id', 'role']);
        });

        DB::table('accounts')
            ->select(['id', 'member_id'])
            ->orderBy('id')
            ->chunkById(500, function ($accounts): void {
                $now = now();

                $rows = $accounts->map(fn ($account) => [
                    'account_id' => $account->id,
                    'user_id' => $account->member_id,
                    'role' => AccountHolderRole::Primary->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                DB::table('account_holders')->insertOrIgnore($rows);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_holders');
    }
};
