<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scans are looked up by their attendance day (the scan badge on the attendance page, linking
 * after an import). MySQL indexes foreign keys by itself; SQLite and PostgreSQL don't.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->index('attendance_id');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropIndex(['attendance_id']);
        });
    }
};
