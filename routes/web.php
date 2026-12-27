<?php

use App\Http\Controllers\DiscoveryHealthController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\Site\CatalogController;
use App\Http\Controllers\Site\FavoriteController;
use App\Http\Controllers\Site\GuideController;
use Illuminate\Support\Facades\Route;

Route::get('manifest.json', ManifestController::class);

// The public comparator. Controllers, not closures: route:cache runs on every boot.
Route::get('/', [CatalogController::class, 'home'])->name('home');
Route::get('/categoria/{category}', [CatalogController::class, 'category'])->name('site.category');
Route::get('/categoria/{category}/{model}', [CatalogController::class, 'model'])->name('site.model');
Route::get('/comparar', [CatalogController::class, 'compare'])->name('site.compare');
Route::get('/produto/{product}', [CatalogController::class, 'product'])->name('site.product');
Route::get('/ofertas', [CatalogController::class, 'deals'])->name('site.deals');
Route::get('/busca', [CatalogController::class, 'search'])->name('site.search');
Route::get('/busca/sugestoes', [CatalogController::class, 'suggest'])->middleware('throttle:60,1')->name('site.suggest');
Route::get('/guias', [GuideController::class, 'index'])->name('site.guides');
Route::get('/guias/{guide}', [GuideController::class, 'show'])->name('site.guide');

Route::middleware('auth')->group(function () {
    Route::get('/favoritos', [FavoriteController::class, 'index'])->name('site.favorites');
    // Registered before the product routes, which would read "avisos" as a product.
    Route::put('/favoritos/avisos', [FavoriteController::class, 'channels'])->name('site.favorites.channels');
    Route::post('/favoritos/avisos/teste', [FavoriteController::class, 'test'])->middleware('throttle:3,1')->name('site.favorites.test');
    Route::post('/favoritos/{product}', [FavoriteController::class, 'store'])->name('site.favorites.store');
    Route::patch('/favoritos/{product}', [FavoriteController::class, 'update'])->name('site.favorites.update');
    Route::delete('/favoritos/{product}', [FavoriteController::class, 'destroy'])->name('site.favorites.destroy');
});

Route::prefix('admin/products')->name('filament.admin.resources.products.')
    ->middleware('auth')
    ->group(function () {
        Route::post('/{product}/fetch', [ProductController::class, 'fetch'])
            ->name('fetch');
    });

Route::get('/health/discovery', DiscoveryHealthController::class)->name('health.discovery');
