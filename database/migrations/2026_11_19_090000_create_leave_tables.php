<?php

use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leave (cuti, izin, sakit): the leave types with their legal numbers, the requests, and a
 * balance ledger. A balance is never stored as one number: it is the sum of grants (12 days on
 * each work anniversary, 30 days of long rest every 5 years) minus what was used, so the
 * remaining unexpired days on any date are always known (UU 27/2026 Pasal 232(4) pays them out
 * when someone leaves). Rules and sources: docs/research/14-leave-rules-and-design.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->string('recap_code', 2);                      // C, S or I in the monthly recap
            $table->unsignedTinyInteger('paid_percent');          // 100, or 0 for unpaid leave
            $table->boolean('uses_balance');                      // annual leave and long rest
            $table->string('unit', 10);                           // working or calendar days
            $table->unsignedSmallInteger('max_days')->nullable(); // per request, e.g. 3 for a wedding
            $table->boolean('requires_attachment');               // doctor's letter
            $table->char('gender', 1)->nullable();                // F for maternity, M for paternity
            $table->boolean('half_day');
            $table->string('law', 150)->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('half_day')->default(false);
            $table->decimal('days', 5, 1);                        // counted when filed, kept for payroll
            $table->string('reason', 500)->nullable();
            $table->string('attachment_path')->nullable();        // private disk, HR only
            $table->string('attachment_name', 150)->nullable();
            $table->string('status', 12);                         // pending, approved, rejected, cancelled
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'start_date']);
            $table->index(['status', 'start_date']);
            $table->index('leave_type_id');
            $table->index('requested_by');
            $table->index('decided_by');
        });

        Schema::create('leave_balance_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            // Grants have no grant_id. Every use, refund or forfeit points at the grant it came from.
            $table->foreignId('grant_id')->nullable()->constrained('leave_balance_entries')->cascadeOnDelete();
            $table->foreignId('leave_request_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                           // grant, adjust, use, refund, forfeit
            $table->decimal('days', 5, 1);                        // + for grant/adjust/refund, - for use/forfeit
            $table->date('date');
            $table->date('expires_on')->nullable();               // grants only; null = never
            $table->string('note', 200)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'leave_type_id']);
            $table->index('grant_id');
            $table->index('leave_request_id');
            $table->index('leave_type_id');
            $table->index('user_id');
        });

        (new LeaveTypeSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_balance_entries');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_types');
    }
};
