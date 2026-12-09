<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_requests', function (Blueprint $table) {
            $table->json('payload')->nullable()->after('payload_fingerprint');
            $table->text('system_prompt')->nullable()->after('payload');
            $table->json('result')->nullable()->after('system_prompt');
            $table->timestamp('queued_at')->nullable()->after('result');
            $table->timestamp('started_at')->nullable()->after('queued_at');
            $table->unsignedInteger('attempts')->default(0)->after('started_at');
        });
    }

    public function down(): void
    {
        Schema::table('ai_requests', function (Blueprint $table) {
            $table->dropColumn(['payload', 'system_prompt', 'result', 'queued_at', 'started_at', 'attempts']);
        });
    }
};
