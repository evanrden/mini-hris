<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_number', 20)->unique();   // NIK karyawan, e.g. EMP-0001
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 20)->nullable();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('position');
            $table->string('employment_status', 20);           // permanent, contract, intern
            $table->date('join_date');
            $table->unsignedBigInteger('base_salary');          // whole rupiah, no decimals
            $table->string('ptkp_status', 5)->default('TK/0'); // tax status, used for PPh 21 later
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
