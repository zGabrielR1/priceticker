<?php

namespace App\Console\Commands;

use App\Enums\NotificationMethods;
use App\Models\User;
use App\Models\Watch;
use App\Services\AlertDeliveryService;
use App\Services\Helpers\NotificationsHelper;
use Illuminate\Console\Command;

class EnableDiscoveryEmail extends Command
{
    protected $signature = 'discovery:enable-email {email : Existing account email} {--test : Queue one clearly labeled test email} {--test-reference=setup-v1 : Stable deduplication reference for this test}';

    protected $description = 'Opt an existing account and its active watches into Resend email alerts';

    public function handle(AlertDeliveryService $service): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user || ! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            $this->error('An existing account with a valid email address is required.');

            return self::FAILURE;
        }
        if (! config('services.resend.key') || config('mail.from.address') === 'hello@example.com') {
            $this->error('Configure RESEND_API_KEY and MAIL_FROM_ADDRESS (a Resend-authorized sender) first.');

            return self::FAILURE;
        }
        NotificationsHelper::setSetting(NotificationMethods::Mail, 'enabled', true);
        $settings = $user->settings ?? [];
        data_set($settings, 'notifications.mail.enabled', true);
        $user->update(['settings' => $settings]);
        foreach (Watch::where('user_id', $user->id)->where('is_active', true)->get() as $watch) {
            $rules = $watch->rules ?? [];
            $rules['channels'] = array_values(array_unique([...$watch->channels(), 'mail']));
            $watch->update(['rules' => $rules]);
        }
        if ($this->option('test')) {
            $service->enqueue($user, [
                'title' => '[TEST] PriceTicker SSD, processor and RAM alerts',
                'body' => 'Your SSD, processor and RAM watches are enabled for email. This is a delivery test, not a new price drop. Real alerts include the product, current BRL price and retailer link. Prices exclude shipping.',
                'url' => rtrim(config('app.url'), '/').'/admin/deal-feed',
            ], 'email-setup-test:'.(string) $this->option('test-reference'));
            $this->info('Test email queued. Run discovery:deliver-emails or wait for the scheduler.');
        }
        $this->info('Email enabled for this account and its active watches. In-app notifications remain available.');

        return self::SUCCESS;
    }
}
