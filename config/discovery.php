<?php

return [
    // Operator-managed: never accept arbitrary fetch URLs from mobile clients.
    // See docs/discovery.md for VTEX and normalized JSON source contracts.
    'sources' => array_replace(
        env('DISCOVERY_PROFILE', 'hardware') === 'hardware' ? require __DIR__.'/discovery-hardware.php' : [],
        json_decode(env('DISCOVERY_SOURCES', '{}'), true, 512, JSON_THROW_ON_ERROR),
    ),
    'webhook_secret' => env('DISCOVERY_WEBHOOK_SECRET', ''),
    'ttl_minutes' => 30,
    'subscriber' => [
        'email' => env('HARDWARE_ALERT_EMAIL'),
        'password' => env('HARDWARE_ALERT_PASSWORD'),
        'ntfy_topic' => env('HARDWARE_ALERT_NTFY_TOPIC'),
    ],
    'alerts' => [
        'require_discount' => env('DISCOVERY_DISCOUNT_ALERTS_ONLY', true),
        'minimum_discount_percent' => 20,
        'minimum_history_days' => 7,
    ],
];
