<?php

namespace App\Services;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\HttpHandler\HttpHandlerFactory;
use GuzzleHttp\Client;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FcmService
{
    private array $credentials;

    private $transport;

    private ?string $lastError = null;

    private $tokenProvider;

    public function __construct(?array $credentials = null, ?callable $transport = null, ?callable $tokenProvider = null)
    {
        if ($credentials === null) {
            $json = config('services.fcm.service_account_json');
            $path = config('services.fcm.service_account_path');
            if (! $json && $path && is_readable($path)) {
                $json = file_get_contents($path);
            }
            $credentials = is_string($json) ? json_decode($json, true) : [];
        }
        $this->credentials = is_array($credentials) ? $credentials : [];
        $this->transport = $transport;
        $this->tokenProvider = $tokenProvider;
    }

    public static function new(): self
    {
        return resolve(static::class);
    }

    public function isConfigured(): bool
    {
        return filled($this->credentials['project_id'] ?? null)
            && filled($this->credentials['client_email'] ?? null)
            && filled($this->credentials['private_key'] ?? null);
    }

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    public function send(string $token, string $title, string $body = '', array $data = []): bool
    {
        $this->lastError = null;
        if (! $this->isConfigured()) {
            $this->lastError = 'NOT_CONFIGURED';

            return false;
        }
        $endpoint = 'https://fcm.googleapis.com/v1/projects/'.rawurlencode($this->credentials['project_id']).'/messages:send';
        $payload = ['message' => [
            'token' => $token,
            'notification' => ['title' => $title, 'body' => $body],
            'data' => array_map(fn ($value) => (string) $value, $data),
            'android' => ['priority' => 'high'],
            'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
        ]];
        try {
            if ($this->transport) {
                $response = ($this->transport)($endpoint, $payload);

                return ! empty($response['name']);
            }
            // Short-lived OAuth credentials replace the retired FCM server-key API.
            for ($authAttempt = 0; $authAttempt < 2; $authAttempt++) {
                $response = Http::withToken($this->accessToken())->acceptJson()->timeout(15)
                    ->retry(3, 200, fn ($e) => $e instanceof ConnectionException || ($e instanceof RequestException && in_array($e->response->status(), [429, 500, 502, 503, 504], true)), throw: false)
                    ->post($endpoint, $payload);
                if ($response->status() === 401 && $authAttempt === 0) {
                    Cache::forget($this->cacheKey());

                    continue;
                }
                if ($response->successful() && is_string($response->json('name'))) {
                    return true;
                }
                $this->lastError = 'HTTP_'.$response->status();
                foreach ((array) $response->json('error.details', []) as $detail) {
                    if (($detail['@type'] ?? '') === 'type.googleapis.com/google.firebase.fcm.v1.FcmError') {
                        $this->lastError = $detail['errorCode'] ?? $this->lastError;
                    }
                }
                break;
            }
        } catch (Throwable $e) {
            $this->lastError = 'TRANSPORT_ERROR';
        }
        // Tokens, credentials and provider response bodies must never enter logs.
        Log::warning('FCM delivery failed', ['code' => $this->lastError]);

        return false;
    }

    public function sendToMany(array $tokens, string $title, string $body = '', array $data = []): int
    {
        $sent = 0;
        foreach (array_unique($tokens) as $token) {
            $sent += (int) $this->send($token, $title, $body, $data);
        }

        return $sent;
    }

    private function cacheKey(): string
    {
        return 'fcm:oauth:'.hash('sha256', json_encode($this->credentials, JSON_THROW_ON_ERROR));
    }

    private function accessToken(): string
    {
        if ($this->tokenProvider) {
            return ($this->tokenProvider)();
        }
        $cached = Cache::get($this->cacheKey());
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $credentials = new ServiceAccountCredentials('https://www.googleapis.com/auth/firebase.messaging', $this->credentials);
        $auth = $credentials->fetchAuthToken(HttpHandlerFactory::build(new Client(['timeout' => 10])));
        if (empty($auth['access_token'])) {
            throw new \RuntimeException('FCM OAuth token unavailable');
        }
        Cache::put($this->cacheKey(), $auth['access_token'], max(1, (int) ($auth['expires_in'] ?? 3600) - 60));

        return $auth['access_token'];
    }
}
