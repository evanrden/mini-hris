<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Raw fingerprint scans.
 *
 * A fingerprint machine records one row per scan (and people often scan twice). The scans are
 * kept as raw data, and the daily attendance row is worked out from them: first scan = clock
 * in, last scan = clock out ("First In, Last Out", as in CATAPA). Scans that were not used
 * stay in the table, so HR can always see what the machine really recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // The number the employee is enrolled under on the fingerprint machine (ZKTeco "PIN",
            // "AC-No.", Fingerspot "PIN"). Often different from the employee number.
            $table->string('machine_pin', 20)->nullable()->unique()->after('employee_number');
        });

        Schema::create('attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('attendance_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');                   // the day this scan counts for
            $table->dateTime('punched_at');
            $table->unsignedTinyInteger('state')->nullable();   // machine in/out flag, stored but not trusted
            $table->string('source', 20)->default('import');
            $table->boolean('is_used')->default(false);  // true = became the clock in or clock out
            $table->timestamps();

            $table->unique(['employee_id', 'punched_at']);   // re-importing the same file adds nothing
            $table->index(['work_date', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_punches');

        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique(['machine_pin']);
            $table->dropColumn('machine_pin');
        });
    }
};
