<?php

namespace App\Console\Commands;

use App\Enums\NotificationMethods;
use App\Models\User;
use App\Models\Watch;
use App\Notifications\Channels\NtfyChannel;
use App\Services\AlertDeliveryService;
use App\Services\Helpers\NotificationsHelper;
use Illuminate\Console\Command;

class EnableDiscoveryNtfy extends Command
{
    protected $signature = 'discovery:enable-ntfy {email : Existing account email} {--test : Queue a labeled phone alert} {--test-reference=setup-v1 : Stable reference for this test}';

    protected $description = 'Enable an unguessable ntfy subscription for an account and its active watches';

    public function handle(AlertDeliveryService $service): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('Account not found.');

            return self::FAILURE;
        }
        $settings = $user->settings ?? [];
        $topic = data_get($settings, 'notifications.ntfy.topic') ?: 'priceticker-'.bin2hex(random_bytes(16));
        if (! preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $topic)) {
            $this->error('The saved ntfy topic is invalid. Use 1–64 letters, digits, hyphens or underscores.');

            return self::FAILURE;
        }
        NotificationsHelper::setSetting(NotificationMethods::Ntfy, 'enabled', true);
        data_set($settings, 'notifications.ntfy.enabled', true);
        data_set($settings, 'notifications.ntfy.topic', $topic);
        $user->update(['settings' => $settings]);
        foreach (Watch::where('user_id', $user->id)->where('is_active', true)->get() as $watch) {
            $rules = $watch->rules ?? [];
            $rules['channels'] = array_values(array_unique([...$watch->channels(), 'ntfy']));
            $watch->update(['rules' => $rules]);
        }
        $url = NtfyChannel::makeUrl(NtfyChannel::getSettings($user)['server_url'], $topic);
        if ($this->option('test')) {
            $service->enqueue($user, [
                'title' => '[TEST] PriceTicker hardware alerts',
                'body' => 'Phone alert test: SSD, processor and RAM watches are active. This is not a price drop. New alerts include the product, price in BRL and retailer link.',
                'url' => 'https://www.ibyte.com.br',
            ], 'ntfy-setup-test:'.(string) $this->option('test-reference'), null, 'ntfy');
            $this->info('Test queued; run discovery:deliver-push or wait for the scheduler.');
        }
        $this->line('Subscription: '.$url);
        $this->info('Treat the topic as a password. Subscribe in the ntfy phone app and allow notifications.');

        return self::SUCCESS;
    }
}
