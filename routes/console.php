<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// NFR-05: check hourly, back up when the newest set is 20 hours old or more.
// Hourly rather than at a fixed time, because a sleeping container can miss a fixed time.
Schedule::command('oppora:backup --max-age=20')->hourly()->withoutOverlapping();
