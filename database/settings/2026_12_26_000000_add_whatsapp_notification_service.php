<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Saved services are read back as an object; an empty list is read back as an array.
        // On by default: nothing is sent until a user adds a number and turns it on.
        $this->migrator->update('app.notification_services', fn (array|object|null $services): array => (array) $services + [
            'whatsapp' => ['enabled' => true, 'driver' => 'callmebot'],
        ]);
    }

    public function down(): void
    {
        $this->migrator->update('app.notification_services', function (array|object|null $services): array {
            $services = (array) $services;
            unset($services['whatsapp']);

            return $services;
        });
    }
};
