<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('discovery:deliver-emails')->everyMinute()->withoutOverlapping(5);

Schedule::command('discovery:deliver-push')->everyMinute()->withoutOverlapping(5);

// The scheduler runs due commands one after another. Poll last, so a slow retailer
// cannot hold back pending alerts or the delivery heartbeat.
Schedule::command('discovery:poll')->everyMinute()->withoutOverlapping(10);
