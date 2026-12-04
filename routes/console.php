<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Leave that falls due on a work anniversary (annual leave, long rest).
Schedule::command('hris:grant-leave')->dailyAt('00:30')->withoutOverlapping();

// A public demo goes back to the seeded data every night: visitors share an Admin login, so they
// can change anything (review 7, security B3). Nothing happens on a normal install (HRIS_DEMO off),
// and nothing happens at all unless the server runs the scheduler.
// --force: the command asks before dropping tables in production, and the scheduler can't answer.
Schedule::command('hris:demo-reset --force')->dailyAt('03:00')->withoutOverlapping()
    ->when(fn () => (bool) config('hris.demo'));

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
