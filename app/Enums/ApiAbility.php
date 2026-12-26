<?php

namespace App\Enums;

enum ApiAbility: string
{
    case MetaExtractionExtract = 'meta-extraction:extract';

    case UserDetail = 'user:detail';

    case ClientConfigRead = 'client-config:read';

    case WatchesRead = 'watches:read';

    case WatchesWrite = 'watches:write';

    case DevicesWrite = 'devices:write';

    case PricesRead = 'prices:read';

    case AlertsRead = 'alerts:read';

    case AlertsWrite = 'alerts:write';

    case AccountManage = 'account:manage';

    public function label(): string
    {
        return match ($this) {
            self::MetaExtractionExtract => __('Extract metadata from a URL'),
            self::UserDetail => __('Read the authenticated account'),
            self::ClientConfigRead => __('Read client capability configuration'),
            self::WatchesRead => __('Read watches and their rules'),
            self::WatchesWrite => __('Create, update and delete watches'),
            self::DevicesWrite => __('Register and remove push devices'),
            self::PricesRead => __('Read product price history'),
            self::AlertsRead => __('Read the alert inbox'),
            self::AlertsWrite => __('Mark alerts as read'),
            self::AccountManage => __('Manage the current API session'),
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::MetaExtractionExtract => 'Meta extraction',
            self::UserDetail, self::AccountManage => 'Account',
            self::ClientConfigRead => 'Client config',
            self::WatchesRead, self::WatchesWrite => 'Watches',
            self::DevicesWrite => 'Devices',
            self::PricesRead => 'Prices',
            self::AlertsRead, self::AlertsWrite => 'Alerts',
        };
    }
}
