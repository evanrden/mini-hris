<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // Last working day. Employees are never deleted once they have history; they get an
            // end date and become inactive, so attendance and payroll records stay intact.
            $table->date('end_date')->nullable()->after('join_date');

            // SQLite does not index foreign keys automatically; these cover the list filters.
            $table->index(['department_id', 'employment_status']);
            $table->index(['is_active', 'name']);
        });

        Schema::table('attendances', function (Blueprint $table) {
            // The unique (employee_id, date) index can't serve "everyone on this date" lookups.
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropIndex(['date']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex(['department_id', 'employment_status']);
            $table->dropIndex(['is_active', 'name']);
            $table->dropColumn('end_date');
        });
    }
};
