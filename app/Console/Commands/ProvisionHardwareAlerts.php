<?php

namespace App\Console\Commands;

use App\Enums\NotificationMethods;
use App\Models\User;
use App\Models\Watch;
use App\Services\Helpers\NotificationsHelper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProvisionHardwareAlerts extends Command
{
    protected $signature = 'discovery:provision-hardware';

    protected $description = 'Provision the configured hardware subscriber once, preserving later subscription changes';

    public function handle(): int
    {
        $email = config('discovery.subscriber.email');
        $password = config('discovery.subscriber.password');
        $topic = config('discovery.subscriber.ntfy_topic');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! is_string($topic) || ! preg_match('/^[a-zA-Z0-9_-]{16,64}$/', $topic)) {
            $this->error('Configure a subscriber email and an unguessable ntfy topic first.');

            return self::FAILURE;
        }
        foreach (['ssd', 'processor', 'ram'] as $category) {
            if (! isset(config('discovery.sources', [])['ibyte-'.$category])) {
                $this->error('Enable DISCOVERY_PROFILE=hardware first.');

                return self::FAILURE;
            }
        }
        $user = User::where('email', $email)->first();
        if ($user && data_get($user->settings, 'hardware_alerts_initialized')) {
            $this->info('Hardware subscriber already provisioned; preferences preserved.');

            return self::SUCCESS;
        }
        if (! $user && (! is_string($password) || strlen($password) < 16)) {
            $this->error('A strong HARDWARE_ALERT_PASSWORD is required to create the subscriber account.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($user, $email, $password, $topic) {
            $user ??= User::create(['name' => 'Hardware alerts', 'email' => $email, 'password' => $password, 'role' => 'user']);
            if ($this->callSilent('discovery:watch-hardware', ['email' => $email]) !== self::SUCCESS) {
                throw new \RuntimeException('Hardware watch setup failed');
            }
            NotificationsHelper::setSetting(NotificationMethods::Ntfy, 'enabled', true);
            $settings = $user->settings ?? [];
            data_set($settings, 'notifications.ntfy.enabled', true);
            data_set($settings, 'notifications.ntfy.topic', $topic);
            data_set($settings, 'notifications.mail.enabled', false);
            data_set($settings, 'hardware_alerts_initialized', true);
            $user->update(['settings' => $settings]);
            foreach (Watch::where('user_id', $user->id)->where('name', 'like', 'Hardware: %')->get() as $watch) {
                $rules = $watch->rules ?? [];
                $rules['channels'] = ['app', 'ntfy'];
                $watch->update(['rules' => $rules]);
            }
        });
        $this->info('Hardware subscriber provisioned. No test alert sent.');

        return self::SUCCESS;
    }
}
