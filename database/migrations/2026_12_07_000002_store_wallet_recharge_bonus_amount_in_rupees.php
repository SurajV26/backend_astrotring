<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_recharge_bonuses', function (Blueprint $table) {
            $table->decimal('amount', 12, 2)->default(0);
        });

        DB::table('wallet_recharge_bonuses')->update(['amount' => DB::raw('amount_subunits / 100.0')]);

        Schema::table('wallet_recharge_bonuses', function (Blueprint $table) {
            $table->unique('amount');
            $table->dropUnique(['amount_subunits']);
            $table->dropColumn('amount_subunits');
        });
    }

    public function down(): void
    {
        Schema::table('wallet_recharge_bonuses', function (Blueprint $table) {
            $table->unsignedInteger('amount_subunits')->default(0);
        });

        DB::table('wallet_recharge_bonuses')->update(['amount_subunits' => DB::raw('ROUND(amount * 100)')]);

        Schema::table('wallet_recharge_bonuses', function (Blueprint $table) {
            $table->unique('amount_subunits');
            $table->dropUnique(['amount']);
            $table->dropColumn('amount');
        });
    }
};
