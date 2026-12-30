<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Stringable;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// A free Render instance sleeps after 15 minutes without a request from outside, and a
// sleeping one reads no prices. A request to its own public address counts as one. It
// cannot wake an instance that is already asleep; the uptime workflow does that.
Schedule::call(fn () => Http::timeout(30)->get(rtrim((string) config('services.keep_awake.url'), '/').'/up'))
    ->name('keep-awake')
    ->everyFiveMinutes()
    ->when(fn () => filled(config('services.keep_awake.url')));

Schedule::command('discovery:deliver-emails')->everyMinute()->withoutOverlapping(5);

Schedule::command('discovery:deliver-push')->everyMinute()->withoutOverlapping(5);

Schedule::command('offers:post-group')->everyFiveMinutes()->withoutOverlapping(5);

// The scheduler runs due commands one after another. Poll last, so a slow retailer
// cannot hold back pending alerts or the delivery heartbeat.
// During a deploy the old server is stopped in the middle of a run and leaves its lock
// behind. Each server has its own lock, so the new one does not wait for that one to
// expire. Both may read the same source for a moment, which only repeats its prices.
Schedule::command('discovery:poll')->everyMinute()->withoutOverlapping(10)
    ->createMutexNameUsing('schedule-discovery-poll-'.gethostname())
    // The command's own output is discarded, so a failed run repeats it in the log.
    ->onFailure(fn (Stringable $output) => Log::warning('discovery:poll failed', ['output' => mb_substr((string) $output, -2000)]));
