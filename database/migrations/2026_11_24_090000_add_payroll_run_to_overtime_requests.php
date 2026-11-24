<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The payroll run that paid an overtime request (set when the run is locked). Overtime approved
 * after its month was locked has none yet and goes into the next open month (docs/research/17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('overtime_requests', function (Blueprint $table) {
            $table->foreignId('payroll_run_id')->nullable()->after('status')->constrained()->nullOnDelete();
        });

        // Overtime in months locked or paid before this column existed was paid by that run:
        // mark it, so it isn't paid again as late overtime.
        // Only overtime approved before the run was locked: one approved later was not on it.
        foreach (DB::table('payroll_runs')->where('status', '!=', 'draft')->get(['id', 'month', 'locked_at']) as $run) {
            $month = CarbonImmutable::parse(substr((string) $run->month, 0, 10));
            DB::table('overtime_requests')->where('status', 'approved')->whereNull('payroll_run_id')
                ->whereBetween('date', [$month->toDateString(), $month->endOfMonth()->toDateString()])
                ->when($run->locked_at, fn ($q) => $q->where('decided_at', '<=', $run->locked_at))
                ->update(['payroll_run_id' => $run->id]);
        }
    }

    public function down(): void
    {
        Schema::table('overtime_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payroll_run_id');
        });
    }
};
