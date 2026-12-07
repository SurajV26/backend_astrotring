<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_recharge_bonuses', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('amount_subunits')->unique();
            $table->unsignedTinyInteger('bonus_percent');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();

        DB::table('wallet_recharge_bonuses')->insert([
            ['amount_subunits' => 20000, 'bonus_percent' => 100, 'created_at' => $now, 'updated_at' => $now],
            ['amount_subunits' => 50000, 'bonus_percent' => 50, 'created_at' => $now, 'updated_at' => $now],
            ['amount_subunits' => 100000, 'bonus_percent' => 5, 'created_at' => $now, 'updated_at' => $now],
            ['amount_subunits' => 200000, 'bonus_percent' => 10, 'created_at' => $now, 'updated_at' => $now],
            ['amount_subunits' => 300000, 'bonus_percent' => 10, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_recharge_bonuses');
    }
};
