<?php

use App\Http\Controllers\AttendanceExportController;
use App\Http\Controllers\LeaveAttachmentController;
use App\Http\Controllers\PayrollExportController;
use App\Http\Controllers\PayslipPdfController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    Route::livewire('employees', 'pages::employees.index')->name('employees.index');
    Route::livewire('departments', 'pages::departments.index')->name('departments.index');
    Route::livewire('attendance', 'pages::attendance.index')->name('attendance.index');
    Route::livewire('attendance/recap', 'pages::attendance.recap')->name('attendance.recap');
    Route::get('attendance/recap/export', [AttendanceExportController::class, 'recap'])->middleware('throttle:exports')->name('attendance.recap.export');
    Route::livewire('holidays', 'pages::holidays.index')->name('holidays.index');
    Route::livewire('leave', 'pages::leave.index')->name('leave.index');
    Route::livewire('overtime', 'pages::overtime.index')->name('overtime.index');
    // Payroll is salary data (UU PDP): HR and admin only, never the viewer login.
    Route::livewire('payroll', 'pages::payroll.index')->middleware('can:view-salary')->name('payroll.index');
    Route::livewire('payroll/tax-before', 'pages::payroll.tax-before')->middleware('can:view-salary')->name('payroll.tax-before');
    Route::livewire('payroll/payslips/{payslip}', 'pages::payroll.payslip')->whereNumber('payslip')->middleware('can:view-salary')->name('payroll.payslip');
    Route::get('payroll/{run}/export/{kind}', PayrollExportController::class)->whereNumber('run')->whereIn('kind', PayrollExportController::KINDS)
        ->middleware(['can:view-salary', 'throttle:payroll-files'])->name('payroll.export');
    Route::get('payroll/payslips/{payslip}/pdf', PayslipPdfController::class)->whereNumber('payslip')->middleware(['can:view-salary', 'throttle:payroll-files'])->name('payroll.payslip.pdf');
    Route::get('overtime/export', [AttendanceExportController::class, 'overtime'])->middleware(['can:view-salary', 'throttle:exports'])->name('overtime.export');
    Route::get('leave/{id}/attachment', LeaveAttachmentController::class)->whereNumber('id')->middleware('throttle:exports')->name('leave.attachment');
    Route::get('attendance/export', [AttendanceExportController::class, 'export'])->middleware('throttle:exports')->name('attendance.export');
    Route::get('attendance/template', [AttendanceExportController::class, 'template'])->middleware('throttle:exports')->name('attendance.template');
    Route::get('attendance/sample-scans', [AttendanceExportController::class, 'sampleScans'])->middleware('throttle:exports')->name('attendance.sample-scans');
});

require __DIR__.'/settings.php';
