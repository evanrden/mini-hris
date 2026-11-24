<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pay and tax of the months before the company used Mini HRIS, per person and year, so the
 * yearly tax in December (or a leaver's last month) covers the whole year at this employer
 * (PMK 168/2023 Pasal 10, 15; docs/research/17 §4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_opening_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('from_month');
            $table->unsignedTinyInteger('to_month');
            $table->unsignedBigInteger('tax_gross');   // pay + employer JKK, JKM and Kesehatan
            $table->unsignedBigInteger('pension');     // the employee's JHT 2% + JP 1%
            $table->unsignedBigInteger('pph21');       // PPh 21 withheld in those months
            $table->string('note', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_opening_balances');
    }
};
