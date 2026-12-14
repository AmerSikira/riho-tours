<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('arrangements', function (Blueprint $table): void {
            $table->unsignedTinyInteger('proforma_payment_days')->nullable();
            $table->unsignedTinyInteger('full_payment_days_before_departure')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('arrangements', function (Blueprint $table): void {
            $table->dropColumn(['proforma_payment_days', 'full_payment_days_before_departure']);
        });
    }
};
