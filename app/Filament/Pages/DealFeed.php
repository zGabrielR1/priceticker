<?php

namespace App\Filament\Pages;

use App\Http\Controllers\Api\V1\DiscoveryController;
use Filament\Pages\Page;
use Illuminate\Http\Request;

class DealFeed extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $title = 'Your price feed';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pages.deal-feed';

    public function getViewData(): array
    {
        $request = Request::create('/api/v1/deals');
        $request->setUserResolver(fn () => auth()->user());
        $controller = app(DiscoveryController::class);

        return [
            'feed' => $controller->index($request)->getData(true),
            'sources' => $controller->sources()->getData(true)['data'],
        ];
    }
}
