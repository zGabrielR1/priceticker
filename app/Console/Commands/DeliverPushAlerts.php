<?php

namespace App\Console\Commands;

use App\Services\AlertDeliveryService;
use Illuminate\Console\Command;

class DeliverPushAlerts extends Command
{
    protected $signature = 'discovery:deliver-push';

    protected $description = 'Deliver pending ntfy and WhatsApp alerts independently of price ingestion';

    public function handle(AlertDeliveryService $service): int
    {
        $failed = 0;
        foreach (['ntfy', 'whatsapp'] as $channel) {
            $counts = $service->deliverDue($channel);
            $this->info($channel.' '.json_encode($counts, JSON_THROW_ON_ERROR));
            $failed += $counts['failed'];
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
