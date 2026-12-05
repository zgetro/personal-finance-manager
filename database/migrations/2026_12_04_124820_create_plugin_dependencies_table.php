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
        Schema::create('plugin_dependencies', function (Blueprint $table) {
            $table->id();
            $table->string('plugin_key');
            $table->string('key');
            $table->string('name');
            $table->string('provider')->nullable();
            $table->string('endpoint')->nullable();
            $table->boolean('is_third_party')->default(true);
            $table->boolean('is_free')->default(true);
            $table->boolean('requires_api_key')->default(false);
            $table->text('api_key')->nullable();
            $table->timestamp('api_key_set_at')->nullable();
            $table->string('status')->default('unknown');
            $table->string('status_message')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->unique(['plugin_key', 'key']);
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plugin_dependencies');
    }
};
