<?php

namespace Tests\Feature\Schedule;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KeepAwakeTest extends TestCase
{
    private function event(): Event
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn (Event $event) => $event->description === 'keep-awake');

        $this->assertNotNull($event);

        return $event;
    }

    public function test_the_site_requests_its_own_public_address(): void
    {
        config(['services.keep_awake.url' => 'https://prices.example.com/']);
        Http::fake();
        $event = $this->event();

        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->filtersPass($this->app));
        $event->run($this->app);

        Http::assertSent(fn ($request) => $request->url() === 'https://prices.example.com/up');
    }

    public function test_nothing_is_requested_without_a_public_address(): void
    {
        config(['services.keep_awake.url' => null]);

        $this->assertFalse($this->event()->filtersPass($this->app));
    }
}
