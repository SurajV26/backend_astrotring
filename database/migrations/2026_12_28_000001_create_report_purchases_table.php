<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('report_purchases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('report_type', 40);
            $table->unsignedBigInteger('report_id');
            $table->unsignedInteger('amount');
            $table->string('currency', 3)->default('INR');
            $table->string('order_id')->nullable()->unique();
            $table->string('payment_id')->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'report_type', 'report_id'], 'report_purchase_owner_unique');
        });
    }
    public function down(): void { Schema::dropIfExists('report_purchases'); }
};
