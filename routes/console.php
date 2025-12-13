<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Define your scheduled tasks here
Schedule::command('penalties:calculate')
    ->dailyAt('02:00')
    ->timezone('Africa/Lagos') // Change to your timezone
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('reminders:contributions')
    ->dailyAt('09:00') // Morning reminder
    ->timezone('Africa/Lagos')
    ->withoutOverlapping()
    ->onOneServer();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
