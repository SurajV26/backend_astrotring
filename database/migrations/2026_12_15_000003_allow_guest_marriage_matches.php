<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $owner = collect(Schema::getColumns('marriage_matches'))->firstWhere('name', 'user_id');
        if ($owner['nullable']) {
            return;
        }

        Schema::table('marriage_matches', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('marriage_matches')->whereNull('user_id')->exists()) {
            throw new RuntimeException('Existing guest matches must be retained before requiring an account again.');
        }

        Schema::table('marriage_matches', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
    }
};