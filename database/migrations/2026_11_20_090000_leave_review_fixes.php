<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fixes from code review 5 (leave):
 *  - an employee with leave requests can't be deleted any more (restrict, like attendance):
 *    their leave is needed for payroll and the Pasal 232(4) payout;
 *  - cancelling keeps the approval record; who cancelled and when is stored separately;
 *  - a grant can exist only once (grant_key is unique), even if two grant runs overlap.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
            $table->foreign('employee_id')->references('id')->on('employees')->restrictOnDelete();
            $table->foreignId('cancelled_by')->nullable()->after('decision_note')->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable()->after('cancelled_by');
            $table->index('cancelled_by');
        });

        // Cancelled before this change: the canceller was stored as the decider.
        DB::table('leave_requests')->where('status', 'cancelled')
            ->update(['cancelled_by' => DB::raw('decided_by'), 'cancelled_at' => DB::raw('decided_at')]);

        Schema::table('leave_balance_entries', function (Blueprint $table) {
            $table->string('grant_key', 60)->nullable()->after('kind')->unique();
        });

        DB::table('leave_balance_entries')->where('kind', 'grant')->orderBy('id')
            ->each(function (object $g) {
                DB::table('leave_balance_entries')->where('id', $g->id)
                    ->update(['grant_key' => $g->employee_id.':'.$g->leave_type_id.':'.substr((string) $g->date, 0, 10)]);
            });
    }

    public function down(): void
    {
        Schema::table('leave_balance_entries', function (Blueprint $table) {
            $table->dropUnique(['grant_key']);
            $table->dropColumn('grant_key');
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropForeign(['cancelled_by']);
            $table->dropIndex(['cancelled_by']);
            $table->dropColumn(['cancelled_by', 'cancelled_at']);
            $table->dropForeign(['employee_id']);
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
        });
    }
};
