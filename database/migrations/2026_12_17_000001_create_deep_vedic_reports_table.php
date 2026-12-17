<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('deep_vedic_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 80);
            $table->string('title', 150);
            $table->json('birth_snapshot');
            $table->json('chart_snapshot');
            $table->json('content')->nullable();
            $table->string('status', 20)->default('processing');
            $table->string('error', 250)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deep_vedic_reports');
    }
};
