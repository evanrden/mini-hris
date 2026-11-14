<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Employee dates as plain Y-m-d. The old `date` cast wrote "2024-09-26 00:00:00" into SQLite's
 * text columns. PostgreSQL and MySQL have real date columns, so there is nothing to change there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach (['join_date', 'end_date'] as $column) {
            DB::table('employees')->whereRaw("length({$column}) > 10")->update([$column => DB::raw("substr({$column}, 1, 10)")]);
        }
    }

    public function down(): void
    {
        // Nothing to undo: plain dates read back the same.
    }
};
