<?php

use Database\Seeders\HolidaySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Holiday calendar: national holidays and cuti bersama (official, loaded here so every install
 * has them) plus company holidays added by HR. One row per date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 100);
            $table->string('type', 20);   // national, cuti_bersama, company
            $table->timestamps();
        });

        (new HolidaySeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};
