<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_report', function (Blueprint $table) {
            $table->string('forecast_stage', 24)->nullable();
            $table->string('hindi_stage', 24)->nullable();
            $table->json('content_hi')->nullable();
        });

        Schema::create('yearly_forecast_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('user_report')->whereNotNull('content_hi')->exists()
            || \Illuminate\Support\Facades\DB::table('yearly_forecast_jobs')->exists()) {
            throw new RuntimeException('Retain the saved translations and drain the queue before rolling this migration back.');
        }

        Schema::dropIfExists('yearly_forecast_jobs');
        Schema::table('user_report', fn (Blueprint $table) => $table->dropColumn(['forecast_stage', 'hindi_stage', 'content_hi']));
    }
};
