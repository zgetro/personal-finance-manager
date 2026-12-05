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
        Schema::table('plugin_dependencies', function (Blueprint $table) {
            $table->string('registration_url')->nullable()->after('requires_api_key');
            $table->string('docs_url')->nullable()->after('registration_url');
            $table->string('api_key_header')->nullable()->after('docs_url');
            $table->string('api_key_prefix')->nullable()->after('api_key_header');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('plugin_dependencies', function (Blueprint $table) {
            $table->dropColumn(['registration_url', 'docs_url', 'api_key_header', 'api_key_prefix']);
        });
    }
};
