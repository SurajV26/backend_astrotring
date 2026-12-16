<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marriage_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('boy_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('girl_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('input_hash', 64);
            $table->json('boy_birth');
            $table->json('girl_birth');
            $table->json('result');
            $table->timestamps();
            $table->unique(['user_id', 'input_hash']);
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('marriage_matches');
    }
};
