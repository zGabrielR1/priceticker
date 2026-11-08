<?php

namespace Tests\Unit;

use App\Services\FcmService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FcmServiceTest extends TestCase
{
    private array $credentials = ['project_id' => 'test-project', 'client_email' => 'service@example.test', 'private_key' => 'test-private-key'];

    public function test_unconfigured_does_not_use_retired_server_key_api(): void
    {
        config(['services.fcm.server_key' => 'old-key']);
        Http::fake();
        $svc = new FcmService([]);
        $this->assertFalse($svc->isConfigured());
        $this->assertFalse($svc->send('tok', 'title', 'body'));
        Http::assertNothingSent();
    }

    public function test_http_v1_uses_bearer_token_and_correct_message_envelope(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/test-project/messages/123'])]);
        $svc = new FcmService($this->credentials, tokenProvider: fn () => 'oauth-token');
        $this->assertTrue($svc->send('device-token', 'Price drop', 'R$ 100', ['watch_id' => 123]));
        Http::assertSent(fn ($request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/test-project/messages:send'
            && $request->hasHeader('Authorization', 'Bearer oauth-token')
            && $request['message']['token'] === 'device-token'
            && $request['message']['data']['watch_id'] === '123'
            && $request['message']['android']['priority'] === 'high');
    }

    public function test_unauthorized_refreshes_oauth_token_once(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::sequence()->push([], 401)->push(['name' => 'message-123'])]);
        $calls = 0;
        $svc = new FcmService($this->credentials, tokenProvider: function () use (&$calls) {
            return 'oauth-'.++$calls;
        });
        $this->assertTrue($svc->send('token', 'Title'));
        $this->assertSame(2, $calls);
        Http::assertSentCount(2);
    }

    public function test_stale_device_returns_specific_error_for_cleanup(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::response(['error' => ['details' => [[
            '@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED',
        ]]]], 404)]);
        $svc = new FcmService($this->credentials, tokenProvider: fn () => 'oauth-token');
        $this->assertFalse($svc->send('old-token', 'Title'));
        $this->assertSame('UNREGISTERED', $svc->lastError());
    }

    public function test_transient_failures_retry_but_permanent_failures_do_not(): void
    {
        Http::fake(['fcm.googleapis.com/*' => Http::sequence()->push([], 503)->push(['name' => 'message-123'])->push([], 403)]);
        $svc = new FcmService($this->credentials, tokenProvider: fn () => 'oauth-token');
        $this->assertTrue($svc->send('token', 'Title'));
        $this->assertFalse($svc->send('token', 'Title'));
        Http::assertSentCount(3);
    }

    public function test_network_failure_returns_false_without_leaking_credentials(): void
    {
        $svc = new FcmService($this->credentials, fn () => throw new \RuntimeException('private-data'));
        $this->assertFalse($svc->send('token', 'Title'));
        $this->assertSame('TRANSPORT_ERROR', $svc->lastError());
    }

    public function test_duplicate_tokens_are_sent_once(): void
    {
        $svc = new FcmService($this->credentials, fn () => ['name' => 'message-123']);
        $this->assertSame(2, $svc->sendToMany(['a', 'b', 'a'], 'Title'));
    }
}
