<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A final settlement for someone whose last working day was recorded after that month's payroll
 * was paid: the month it settles (the last tax period stays that month, PMK 168/2023 Pasal 1
 * and 15; docs/research/17 §3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            $table->date('settlement_for')->nullable()->after('tax_method');
        });
    }

    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            $table->dropColumn('settlement_for');
        });
    }
};
