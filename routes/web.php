<?php

use App\Http\Controllers\AttendanceExportController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::livewire('employees', 'pages::employees.index')->name('employees.index');
    Route::livewire('departments', 'pages::departments.index')->name('departments.index');
    Route::livewire('attendance', 'pages::attendance.index')->name('attendance.index');
    Route::get('attendance/export', [AttendanceExportController::class, 'export'])->name('attendance.export');
    Route::get('attendance/template', [AttendanceExportController::class, 'template'])->name('attendance.template');
});

require __DIR__.'/settings.php';
