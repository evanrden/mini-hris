<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::livewire('employees', 'pages::employees.index')->name('employees.index');
    Route::livewire('departments', 'pages::departments.index')->name('departments.index');
    Route::livewire('attendance', 'pages::attendance.index')->name('attendance.index');
});

require __DIR__.'/settings.php';
