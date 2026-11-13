<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Scans are looked up by their attendance day (the scan badge on the attendance page, linking
 * after an import). MySQL indexes foreign keys by itself, so it's skipped there (a second index
 * would also make the rollback fail: MySQL refuses to drop the index a foreign key uses).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            return;
        }

        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->index('attendance_id');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            return;
        }

        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropIndex(['attendance_id']);
        });
    }
};
