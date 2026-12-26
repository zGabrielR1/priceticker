<?php

namespace App\Http\Controllers\Site;

use App\Enums\NotificationMethods;
use App\Http\Controllers\Controller;
use App\Models\CatalogProduct;
use App\Models\Favorite;
use App\Models\User;
use App\Notifications\Channels\NtfyChannel;
use App\Services\Helpers\NotificationsHelper;
use App\Services\WhatsAppClient;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class FavoriteController extends Controller
{
    public const array SENSITIVITIES = [15, 20, 30, 40];

    public function index(#[CurrentUser] User $user): View
    {
        return view('site.favorites', [
            'user' => $user,
            'favorites' => Favorite::query()->where('user_id', $user->id)->with('product')->latest('id')->get(),
            'whatsapp' => WhatsAppClient::settings($user),
            'whatsappOn' => NotificationsHelper::getUserEnabled($user, NotificationMethods::Whatsapp),
            'whatsappAvailable' => NotificationsHelper::isEnabled(NotificationMethods::Whatsapp),
            'ntfyOn' => NotificationsHelper::getUserEnabled($user, NotificationMethods::Ntfy),
            'ntfyAvailable' => NotificationsHelper::isEnabled(NotificationMethods::Ntfy),
            'ntfyTopic' => (string) $user->getNotificationSettings(NotificationMethods::Ntfy, 'topic', ''),
            'alerts' => $user->notifications()->latest()->limit(10)->get()->filter(fn ($notification): bool => isset($notification->data['title'])),
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request, CatalogProduct $product): JsonResponse|RedirectResponse
    {
        Favorite::query()->firstOrCreate(['user_id' => $user->id, 'product_id' => $product->id], [
            'min_drop_percent' => config()->integer('comparator.alerts.default_drop_percent'),
        ]);

        return $request->expectsJson() ? response()->json(['favorite' => true]) : back()->with('status', 'Produto adicionado aos favoritos.');
    }

    public function update(#[CurrentUser] User $user, Request $request, CatalogProduct $product): RedirectResponse
    {
        $data = $request->validate([
            'min_drop_percent' => ['required', 'integer', Rule::in(self::SENSITIVITIES)],
            'alerts_enabled' => ['required', 'boolean'],
        ]);
        // A new threshold must be confirmed from the start.
        Favorite::query()->where('user_id', $user->id)->where('product_id', $product->id)->firstOrFail()
            ->update($data + ['candidate_price' => null, 'candidate_since' => null]);

        return back()->with('status', 'Alerta atualizado.');
    }

    public function destroy(#[CurrentUser] User $user, Request $request, CatalogProduct $product): JsonResponse|RedirectResponse
    {
        Favorite::query()->where('user_id', $user->id)->where('product_id', $product->id)->delete();

        return $request->expectsJson() ? response()->json(['favorite' => false]) : back()->with('status', 'Produto removido dos favoritos.');
    }

    public function channels(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $request->merge(['phone' => preg_replace('~\D~', '', (string) $request->string('phone'))]);
        $data = $request->validate([
            'whatsapp' => ['required', 'boolean'],
            'phone' => ['nullable', 'required_if_accepted:whatsapp', 'digits_between:10,15'],
            'api_key' => ['nullable', 'string', 'max:100'],
            'ntfy' => ['required', 'boolean'],
            // Anyone who knows a topic can read it, so a guessable one is refused.
            'topic' => ['nullable', 'required_if_accepted:ntfy', 'regex:/^[A-Za-z0-9_-]{12,64}$/'],
        ], [
            'phone.*' => 'Informe o número com DDI e DDD, só dígitos. Exemplo: 5511999999999.',
            'topic.*' => 'O tópico precisa de 12 a 64 letras, números, "-" ou "_". Use algo difícil de adivinhar.',
        ]);
        $settings = $user->settings ?? [];
        data_set($settings, 'notifications.whatsapp.enabled', (bool) $data['whatsapp']);
        data_set($settings, 'notifications.whatsapp.phone', $data['phone'] ?? '');
        if (filled($data['api_key'] ?? null)) {
            data_set($settings, 'notifications.whatsapp.api_key', trim($data['api_key']));
        }
        data_set($settings, 'notifications.ntfy.enabled', (bool) $data['ntfy']);
        data_set($settings, 'notifications.ntfy.topic', $data['topic'] ?? '');
        $user->update(['settings' => $settings]);

        return back()->with('status', 'Avisos no celular atualizados.');
    }

    /** Send one real message now to every phone channel the user turned on. */
    public function test(#[CurrentUser] User $user, WhatsAppClient $whatsapp): RedirectResponse
    {
        $message = [
            'title' => 'Teste do '.config('app.name'),
            'body' => 'Seus alertas de queda forte vão chegar por aqui.',
            'url' => route('site.favorites'),
        ];
        $sent = [];
        $errors = [];
        if (NotificationsHelper::isEnabled(NotificationMethods::Whatsapp) && NotificationsHelper::getUserEnabled($user, NotificationMethods::Whatsapp)) {
            $error = WhatsAppClient::missing($user) ?? $this->attempt(fn (): bool => $whatsapp->send($user, $message)['id'] !== null);
            $error === null ? $sent[] = 'WhatsApp' : $errors[] = 'WhatsApp: '.$error;
        }
        if (NotificationsHelper::isEnabled(NotificationMethods::Ntfy) && NotificationsHelper::getUserEnabled($user, NotificationMethods::Ntfy)) {
            $error = $this->attempt(function () use ($user, $message): bool {
                $settings = NtfyChannel::getSettings($user);
                $request = Http::acceptJson()->timeout(15)->withoutRedirecting();
                if (! empty($settings['username']) && ! empty($settings['password'])) {
                    $request = $request->withBasicAuth($settings['username'], $settings['password']);
                }

                return $request->post(rtrim($settings['server_url'], '/'), [
                    'topic' => $settings['topic'], 'title' => $message['title'], 'message' => $message['body'], 'click' => $message['url'],
                ])->successful();
            });
            $error === null ? $sent[] = 'ntfy' : $errors[] = 'ntfy: '.$error;
        }

        return back()
            ->with('status', $sent === [] ? null : 'Mensagem de teste enviada por '.implode(' e ', $sent).'. Confira o celular.')
            ->with('error', $errors !== [] ? implode(' ', $errors) : ($sent === [] ? 'Ative e salve um canal antes de testar.' : null));
    }

    private function attempt(callable $send): ?string
    {
        try {
            return $send() ? null : 'o serviço recusou a mensagem. Confira os dados e tente de novo.';
        } catch (Throwable) {
            // The exception text can hold the request URL, which carries the user's key.
            return 'o serviço não respondeu. Tente de novo em alguns minutos.';
        }
    }
}
