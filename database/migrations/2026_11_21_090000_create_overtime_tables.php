<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Overtime (kerja lembur). One request per person per day: the planned hours, who ordered it
 * and when the employee's agreement was recorded (UU 27/2026 Pasal 116(1) needs both), and the
 * decision. What is paid is worked out from the attendance when needed (OvertimeCalculator),
 * so a later import of the scans is always taken into account.
 *
 * Employees get a fixed allowance (tunjangan tetap): the overtime hourly wage is
 * (basic + fixed allowance) / 173 (Pasal 116(3)), and the payslip will use it too.
 * Rules and sources: docs/research/15-overtime-rules-and-design.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->unsignedBigInteger('fixed_allowance')->default(0)->after('base_salary');   // whole rupiah per month
        });

        Schema::create('overtime_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();   // payroll needs it
            $table->date('date');
            $table->string('start_time', 5);                    // HH:MM, same day (no midnight crossing yet)
            $table->string('end_time', 5);
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->unsignedSmallInteger('planned_minutes');    // end - start - break, kept for the weekly cap
            $table->string('reason', 300);
            $table->string('status', 12);                       // pending, approved, rejected, cancelled
            $table->foreignId('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('consent_at')->nullable();        // the employee agreed (recorded by HR)
            $table->foreignId('consent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'date']);
            $table->index(['status', 'date']);
            $table->index('ordered_by');
            $table->index('consent_by');
            $table->index('decided_by');
            $table->index('cancelled_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overtime_requests');
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('fixed_allowance');
        });
    }
};
