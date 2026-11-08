<?php

namespace App\Console\Commands;

use App\Services\AlertDeliveryService;
use Illuminate\Console\Command;

class DeliverPushAlerts extends Command
{
    protected $signature = 'discovery:deliver-push';

    protected $description = 'Deliver pending ntfy alerts independently of price ingestion';

    public function handle(AlertDeliveryService $service): int
    {
        $counts = $service->deliverDue('ntfy');
        $this->info(json_encode($counts, JSON_THROW_ON_ERROR));

        return $counts['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
