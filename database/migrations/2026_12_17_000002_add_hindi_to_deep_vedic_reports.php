<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('deep_vedic_reports', function (Blueprint $table) {
            $table->json('content_hi')->nullable();
            $table->string('hindi_status', 20)->default('available');
        });
    }

    public function down(): void
    {
        Schema::table('deep_vedic_reports', function (Blueprint $table) {
            $table->dropColumn(['content_hi', 'hindi_status']);
        });
    }
};
