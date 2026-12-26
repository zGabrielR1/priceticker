<?php

namespace App\Services;

use App\Enums\NotificationMethods;
use App\Models\User;
use App\Services\Helpers\NotificationsHelper;
use App\Services\Helpers\SecretSettingsHelper;
use Illuminate\Support\Facades\Http;

/**
 * Sends a WhatsApp message through one of two services:
 *
 * - callmebot: free and personal. Each user activates it from their own phone.
 * - cloud: the official WhatsApp Business Cloud API. An alert starts the conversation,
 *   so Meta requires an approved template with three body parameters: title, text, link.
 */
class WhatsAppClient
{
    public const string CALLMEBOT = 'callmebot';

    public const string CLOUD = 'cloud';

    /** @return array{driver: string, phone: string, api_key: string, access_token: string, phone_number_id: string, template: string, language: string} */
    public static function settings(User $user): array
    {
        $app = NotificationsHelper::getSettings(NotificationMethods::Whatsapp);

        return [
            'driver' => ($app['driver'] ?? '') ?: self::CALLMEBOT,
            'phone' => (string) preg_replace('~\D~', '', (string) $user->getNotificationSettings(NotificationMethods::Whatsapp, 'phone', '')),
            'api_key' => (string) $user->getNotificationSettings(NotificationMethods::Whatsapp, 'api_key', ''),
            'access_token' => (string) SecretSettingsHelper::decrypt($app['access_token'] ?? null),
            'phone_number_id' => (string) ($app['phone_number_id'] ?? ''),
            'template' => ($app['template'] ?? '') ?: 'queda_de_preco',
            'language' => ($app['language'] ?? '') ?: 'pt_BR',
        ];
    }

    /** What is still missing before a message can be sent, or null when it is ready. */
    public static function missing(User $user): ?string
    {
        $settings = self::settings($user);

        return match (true) {
            $settings['phone'] === '' => 'Informe o número do WhatsApp com DDI e DDD.',
            $settings['driver'] === self::CALLMEBOT && $settings['api_key'] === '' => 'Informe a chave do CallMeBot.',
            $settings['driver'] === self::CLOUD && ($settings['access_token'] === '' || $settings['phone_number_id'] === '') => 'O administrador ainda não configurou a API do WhatsApp.',
            default => null,
        };
    }

    /**
     * @param  array{title: string, body: string, url: string}  $message
     * @return array{code: int, id: ?string}
     */
    public function send(User $user, array $message): array
    {
        $settings = self::settings($user);
        $request = Http::acceptJson()->timeout(20)->withoutRedirecting();

        if ($settings['driver'] === self::CLOUD) {
            // Template parameters cannot hold line breaks.
            $parameters = array_map(fn (string $text): array => ['type' => 'text', 'text' => trim((string) preg_replace('~\s+~', ' ', $text))],
                [$message['title'], $message['body'], $message['url']]);
            $response = $request->withToken($settings['access_token'])
                ->post('https://graph.facebook.com/v23.0/'.rawurlencode($settings['phone_number_id']).'/messages', [
                    'messaging_product' => 'whatsapp', 'to' => $settings['phone'], 'type' => 'template',
                    'template' => [
                        'name' => $settings['template'], 'language' => ['code' => $settings['language']],
                        'components' => [['type' => 'body', 'parameters' => $parameters]],
                    ],
                ]);

            return ['code' => $response->status(), 'id' => $response->successful() ? $response->json('messages.0.id') : null];
        }

        $response = $request->get('https://api.callmebot.com/whatsapp.php', [
            'phone' => $settings['phone'], 'apikey' => $settings['api_key'],
            'text' => '*'.$message['title']."*\n".$message['body']."\n".$message['url'],
        ]);
        // CallMeBot answers 200 with an HTML page even for a wrong key.
        $accepted = $response->successful() && preg_match('~message (?:queued|sent)|will receive it~i', $response->body()) === 1;

        return ['code' => $response->successful() && ! $accepted ? 422 : $response->status(), 'id' => $accepted ? 'callmebot' : null];
    }
}
