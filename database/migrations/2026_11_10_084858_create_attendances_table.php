<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->dateTime('clock_in');
            $table->dateTime('clock_out')->nullable();   // empty until the employee clocks out
            $table->timestamps();

            $table->unique(['employee_id', 'date']);     // one attendance row per employee per day
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
