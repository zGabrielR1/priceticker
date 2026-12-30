<?php

namespace App\Console\Commands;

use App\Services\Comparator\GroupOffers;
use Illuminate\Console\Command;

class PostGroupOffers extends Command
{
    protected $signature = 'offers:post-group';

    protected $description = 'Post the next confirmed heavy drop to the WhatsApp deals group';

    public function handle(GroupOffers $offers): int
    {
        if (! $offers->isConfigured()) {
            return self::SUCCESS;
        }
        if (! $offers->post()) {
            $this->error('WhatsApp did not take the message.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
