<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dates become the only source of truth for "is this person employed".
 *
 * Before: an is_active switch next to join_date/end_date. The two could disagree (a future
 * end date never flipped the switch, history disappeared once someone left).
 * After: employed on day D = join_date <= D and (no end_date or end_date >= D).
 *
 * Also: attendance can no longer be deleted together with an employee (restrict, not cascade).
 */
return new class extends Migration
{
    public function up(): void
    {
        // People switched off without an end date get one, so nobody silently becomes "active" again.
        DB::table('employees')
            ->where('is_active', false)
            ->whereNull('end_date')
            ->update(['end_date' => DB::raw('date(updated_at)')]);

        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex(['is_active', 'name']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('is_active');
            $table->index(['end_date', 'name']);
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
            $table->foreign('employee_id')->references('id')->on('employees')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex(['end_date', 'name']);
            $table->boolean('is_active')->default(true);
        });

        DB::table('employees')->whereNotNull('end_date')->where('end_date', '<', now()->toDateString())->update(['is_active' => false]);

        Schema::table('employees', function (Blueprint $table) {
            $table->index(['is_active', 'name']);
        });
    }
};
