<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

\Illuminate\Support\Facades\Schedule::command('discovery:poll')->everyMinute()->withoutOverlapping(10);

\Illuminate\Support\Facades\Schedule::command('discovery:deliver-emails')->everyMinute()->withoutOverlapping(5);

\Illuminate\Support\Facades\Schedule::command('discovery:deliver-push')->everyMinute()->withoutOverlapping(5);
