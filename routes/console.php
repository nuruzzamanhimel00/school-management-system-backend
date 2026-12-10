<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Scheduled notices go live (and their e-mail is queued) within a minute of their publish time.
Schedule::command('notices:publish-due')->everyMinute()->withoutOverlapping();

// Late fines grow by the day.
Schedule::command('fees:apply-fines')->dailyAt('00:15')->withoutOverlapping();
