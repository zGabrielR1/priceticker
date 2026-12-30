<?php

namespace App\Services\Comparator;

use App\Models\CatalogProduct;
use App\Models\GroupPost;
use App\Support\Brl;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Posts heavy drops to one WhatsApp group through Green API, which drives an ordinary
 * WhatsApp account. A drop has to pass the same proof as a favorite alert, and only a
 * few go out each day, so the group stays worth reading and the number looks human.
 */
class GroupOffers
{
    public function isConfigured(): bool
    {
        return filled(config('services.whatsapp_group.instance'))
            && filled(config('services.whatsapp_group.token'))
            && filled(config('services.whatsapp_group.chat_id'));
    }

    /**
     * Send at most one message.
     *
     * @return bool False only when a message was due and WhatsApp did not take it.
     */
    public function post(): bool
    {
        // The first run greets the group, which shows at once that the connection works.
        if (! GroupPost::query()->whereNull('product_id')->exists()) {
            if (! $this->send("*PriceTicker conectado*\nAs quedas fortes de preço vão aparecer aqui.\n".route('home'))) {
                return false;
            }
            GroupPost::create(['posted_at' => now()]);

            return true;
        }

        $drop = $this->nextDrop();
        $sentToday = GroupPost::query()->whereNotNull('product_id')->where('posted_at', '>', now()->subDay())->count();
        if ($drop === null || $sentToday >= config()->integer('services.whatsapp_group.daily_limit')) {
            return true;
        }
        [$post, $product] = $drop;
        if (! $this->send($this->message($product))) {
            return false;
        }
        $post->update(['price' => $product->best_price, 'posted_at' => now(), 'candidate_price' => null, 'candidate_since' => null]);

        return true;
    }

    /**
     * Note every current heavy drop and return the deepest one that is proven and new.
     *
     * @return array{0: GroupPost, 1: CatalogProduct}|null
     */
    private function nextDrop(): ?array
    {
        $percent = config()->integer('comparator.alerts.default_drop_percent');
        $products = CatalogProduct::query()
            ->where('drop_percent', '>=', $percent)
            ->where('history_days', '>=', config()->integer('comparator.alerts.min_history_days'))
            ->where('best_checked_at', '>=', now()->subMinutes(config()->integer('comparator.alerts.max_offer_age_minutes')))
            ->orderByDesc('drop_percent')->get()
            ->filter(fn (CatalogProduct $product): bool => FavoriteAlerts::isHeavyDrop($product, $percent));

        // A drop that ended has to be confirmed again, and may be news after a while.
        $gone = GroupPost::query()->whereNotNull('product_id')->whereNotIn('product_id', $products->modelKeys());
        (clone $gone)->update(['candidate_price' => null, 'candidate_since' => null]);
        (clone $gone)->where('posted_at', '<', now()->subDays(config()->integer('comparator.alerts.rearm_days')))->update(['price' => null]);

        $next = null;
        foreach ($products as $product) {
            $post = GroupPost::query()->firstOrCreate(['product_id' => $product->id]);
            $price = (float) $product->best_price;
            $seenAt = $product->best_checked_at;
            if ($post->price !== null && $price > $post->price * (1 - config()->integer('comparator.alerts.repeat_drop_percent') / 100)) {
                continue;
            }
            if ($post->candidate_since === null || $price > (float) $post->candidate_price * 1.02) {
                $post->update(['candidate_price' => $price, 'candidate_since' => $seenAt]);

                continue;
            }
            if ($post->candidate_since->copy()->addMinutes(config()->integer('comparator.alerts.confirm_minutes'))->gt($seenAt)) {
                continue;
            }
            $next ??= [$post, $product];
        }

        return $next;
    }

    private function message(CatalogProduct $product): string
    {
        $store = config('comparator.stores.'.$product->best_store.'.name', $product->best_store);

        return sprintf("*%s*\n%s na %s, %s%% abaixo do preço mediano de 30 dias (%s).\nFrete não incluído.\n%s",
            $product->title, Brl::format($product->best_price), $store, number_format($product->drop_percent, 0),
            Brl::format($product->median_price), route('site.product', $product));
    }

    private function send(string $text): bool
    {
        $config = config('services.whatsapp_group');
        try {
            $response = Http::acceptJson()->timeout(20)->withoutRedirecting()
                ->post(rtrim($config['api_url'], '/').'/waInstance'.$config['instance'].'/sendMessage/'.$config['token'],
                    ['chatId' => $config['chat_id'], 'message' => $text]);
        } catch (Throwable $e) {
            // The address holds the token, so only the kind of failure is kept.
            Log::warning('WhatsApp group message not sent', ['error' => class_basename($e)]);

            return false;
        }
        if (! $response->successful() || blank($response->json('idMessage'))) {
            Log::warning('WhatsApp group message not sent', ['status' => $response->status()]);

            return false;
        }

        return true;
    }
}
