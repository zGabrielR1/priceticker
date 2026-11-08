<?php

namespace App\Console\Commands;

use App\Services\AlertDeliveryService;
use Illuminate\Console\Command;

class DeliverAlertEmails extends Command
{
    protected $signature = 'discovery:deliver-emails';

    protected $description = 'Deliver pending Resend alerts with bounded retries and idempotency';

    public function handle(AlertDeliveryService $service): int
    {
        $counts = $service->deliverDue();
        $this->info(json_encode($counts, JSON_THROW_ON_ERROR));

        return $counts['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
