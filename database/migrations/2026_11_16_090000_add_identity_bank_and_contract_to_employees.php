<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch C1: Indonesian employee data (docs/research/06 §1, §3, §5).
 * ID and bank numbers are stored encrypted (text columns, Laravel `encrypted` cast);
 * nik_hash is a keyed hash so a NIK can be kept unique and searched without decrypting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('gender', 1)->nullable();            // M / F (needed to check the NIK)
            $table->date('birth_date')->nullable();
            $table->text('nik')->nullable();                    // encrypted, 16 digits
            $table->string('nik_hash', 64)->nullable()->unique();
            $table->text('npwp')->nullable();                   // encrypted, 16 digits (15 for old ones)
            $table->text('bpjs_kesehatan_no')->nullable();      // encrypted, 13 digits
            $table->text('bpjs_ketenagakerjaan_no')->nullable(); // encrypted, 11 digits (KPJ)
            $table->string('bank_name', 50)->nullable();
            $table->text('bank_account_number')->nullable();    // encrypted
            $table->string('bank_account_name')->nullable();
            $table->date('probation_end_date')->nullable();     // PKWTT only, max 3 months
            $table->date('contract_end_date')->nullable()->index(); // PKWT / internship end
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique(['nik_hash']);
            $table->dropIndex(['contract_end_date']);
            $table->dropColumn([
                'gender', 'birth_date', 'nik', 'nik_hash', 'npwp', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no',
                'bank_name', 'bank_account_number', 'bank_account_name', 'probation_end_date', 'contract_end_date',
            ]);
        });
    }
};
