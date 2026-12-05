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
        Schema::table('household_members', function (Blueprint $table) {
            $table->char('currency_code', 3)->nullable()->after('role');
        });

        Schema::table('household_invitations', function (Blueprint $table) {
            $table->char('currency_code', 3)->nullable()->after('role');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('household_members', function (Blueprint $table) {
            $table->dropColumn('currency_code');
        });

        Schema::table('household_invitations', function (Blueprint $table) {
            $table->dropColumn('currency_code');
        });
    }
};
