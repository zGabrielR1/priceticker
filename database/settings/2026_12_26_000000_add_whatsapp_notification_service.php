<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // On by default: nothing is sent until a user adds a number and turns it on.
        $this->migrator->update('app.notification_services', fn (?array $services): array => ($services ?? []) + [
            'whatsapp' => ['enabled' => true, 'driver' => 'callmebot'],
        ]);
    }

    public function down(): void
    {
        $this->migrator->update('app.notification_services', function (?array $services): array {
            unset($services['whatsapp']);

            return $services ?? [];
        });
    }
};
