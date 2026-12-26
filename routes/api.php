<?php

use App\Enums\ApiAbility;
use App\Http\Controllers\Api\ClientConfigController;
use App\Http\Controllers\Api\MetaExtractionController;
use App\Http\Controllers\Api\V1\AlertController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\DiscoveryController;
use App\Http\Controllers\Api\V1\PriceHistoryController;
use App\Http\Controllers\Api\V1\WatchController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user()->only(['id', 'name', 'email']);
})->middleware(['auth:sanctum', 'ability:'.ApiAbility::UserDetail->value])->name('api.user');

Route::post('/meta-extraction', MetaExtractionController::class)
    ->middleware(['auth:sanctum', 'ability:'.ApiAbility::MetaExtractionExtract->value, 'throttle:api'])
    ->name('api.meta-extraction');

Route::get('/client-config', ClientConfigController::class)
    ->middleware(['auth:sanctum', 'ability:'.ApiAbility::ClientConfigRead->value, 'throttle:api'])
    ->name('api.client-config');

// Versioned mobile API (v1). Every authenticated route names the ability it
// needs: a token minted for one client must not be able to drive another
// surface. Issued tokens carry '*' today, so the mobile app keeps working.
Route::prefix('v1')->group(function () {
    Route::post('/auth/token', [AuthController::class, 'token'])
        ->middleware('throttle:auth')->name('api.v1.auth.token');
    Route::post('/auth/revoke', [AuthController::class, 'revoke'])
        ->middleware(['auth:sanctum', 'ability:'.ApiAbility::AccountManage->value])
        ->name('api.v1.auth.revoke');

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::get('/watches', [WatchController::class, 'index'])
            ->middleware('ability:'.ApiAbility::WatchesRead->value)->name('watches.index');
        Route::post('/watches', [WatchController::class, 'store'])
            ->middleware('ability:'.ApiAbility::WatchesWrite->value)->name('watches.store');
        Route::get('/watches/{watch}', [WatchController::class, 'show'])
            ->middleware('ability:'.ApiAbility::WatchesRead->value)->name('watches.show');
        Route::put('/watches/{watch}', [WatchController::class, 'update'])
            ->middleware('ability:'.ApiAbility::WatchesWrite->value)->name('watches.update');
        Route::delete('/watches/{watch}', [WatchController::class, 'destroy'])
            ->middleware('ability:'.ApiAbility::WatchesWrite->value)->name('watches.destroy');

        Route::post('/devices', [DeviceController::class, 'store'])
            ->middleware('ability:'.ApiAbility::DevicesWrite->value)->name('api.v1.devices.store');
        Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])
            ->middleware('ability:'.ApiAbility::DevicesWrite->value)->name('api.v1.devices.destroy');

        Route::get('/products/{product}/prices', [PriceHistoryController::class, 'index'])
            ->middleware('ability:'.ApiAbility::PricesRead->value)->name('api.v1.products.prices');

        Route::get('/alerts', [AlertController::class, 'index'])
            ->middleware('ability:'.ApiAbility::AlertsRead->value)->name('api.v1.alerts.index');
        Route::post('/alerts/{id}/read', [AlertController::class, 'markRead'])
            ->middleware('ability:'.ApiAbility::AlertsWrite->value)->name('api.v1.alerts.read');
    });
});

// Automation uses source-bound HMAC, not a mobile token. No URLs are fetched here.
Route::post('/v1/discovery/{source}/events', [DiscoveryController::class, 'ingest'])
    ->middleware('throttle:api')->name('api.v1.discovery.ingest');
Route::get('/v1/deals', [DiscoveryController::class, 'index'])
    ->middleware(['auth:sanctum', 'ability:'.ApiAbility::WatchesRead->value, 'throttle:api'])->name('api.v1.deals');
Route::get('/v1/discovery/sources', [DiscoveryController::class, 'sources'])
    ->middleware(['auth:sanctum', 'ability:'.ApiAbility::WatchesRead->value, 'throttle:api'])->name('api.v1.discovery.sources');
