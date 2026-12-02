<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('otp:prune')->hourly();
Schedule::command('tasks:remind')->dailyAt('08:00')->withoutOverlapping();
Schedule::command('exports:prune')->dailyAt('03:30')->withoutOverlapping();
