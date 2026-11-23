<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll (penggajian): one run per month, one payslip per employee in it, the payslip's lines,
 * and the one-off items HR adds (THR, bonus, deductions). Rules: docs/research/16.
 *
 * A payslip keeps a copy of what was true when it was made (name, position, PTKP status, bank
 * account), so changing the employee later never changes a payslip already given. Payslips
 * are never deleted: wage claims have no time limit (UU 27/2026 Pasal 152).
 */
return new class extends Migration
{
    public function up(): void
    {
        // A married female employee is taxed on her own PTKP only, unless she shows a letter
        // from the kecamatan that her husband has no income (PMK 168/2023 Pasal 9(2)-(3)).
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('husband_no_income')->default(false)->after('ptkp_status');
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->date('month')->unique();                     // the 1st of the month
            $table->string('status', 10);                        // draft, locked, paid
            $table->date('pay_date')->nullable();
            $table->foreignId('calculated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('calculated_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->json('history')->nullable();                 // who did what, with unlock reasons
            $table->timestamps();

            $table->index('calculated_by');
            $table->index('locked_by');
            $table->index('paid_by');
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            // Copied from the employee when calculated:
            $table->string('employee_number', 20);
            $table->string('name');
            $table->string('department')->nullable();
            $table->string('position');
            $table->string('employment_status', 12);
            $table->string('ptkp_status', 5);                    // the status the tax used
            $table->string('tax_method', 12);                    // ter, annual, intern
            $table->unsignedSmallInteger('ter_rate_bp')->nullable();   // 175 = 1.75%
            $table->string('bank_name')->nullable();
            $table->text('bank_account_number')->nullable();     // encrypted, like on the employee
            $table->string('bank_account_name')->nullable();
            // Totals (whole rupiah):
            $table->bigInteger('earnings');                      // the earning lines added up
            $table->bigInteger('tax_gross');                     // what PPh 21 was worked out on
            $table->bigInteger('employee_bpjs');
            $table->bigInteger('employer_bpjs');
            $table->bigInteger('pph21');                         // negative = refund
            $table->bigInteger('final_tax')->default(0);         // PP 68/2009, on a leave payout
            $table->bigInteger('other_deductions')->default(0);  // PP 36 Pasal 63 items
            $table->bigInteger('net_pay');
            $table->json('notes')->nullable();                   // warnings and the day counts
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_id']);
            $table->index('employee_id');
        });

        Schema::create('payslip_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payslip_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                          // earning, deduction, employer
            $table->string('code', 30);                          // basic, absence, jht, pph21, ...
            $table->string('label');
            $table->bigInteger('amount');                        // always >= 0; kind says the direction
            $table->string('basis')->nullable();                 // "2 days x Rp 428,571"
            $table->boolean('taxable')->default(false);          // counts in the PPh 21 gross (a cut lowers it)
            $table->string('a1_bucket', 30)->nullable();         // Coretax BPA1 column
            $table->unsignedSmallInteger('position');
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('month');
            $table->string('type', 20);                          // thr, bonus, other_income, deduction, waive_absence
            $table->string('deduction_kind', 20)->nullable();    // fine, damages, advance, rent, debt, overpaid
            $table->bigInteger('amount')->default(0);
            $table->string('note', 300);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['month', 'employee_id']);
            $table->index('employee_id');
            $table->index('created_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payslip_lines');
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_runs');
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('husband_no_income');
        });
    }
};
