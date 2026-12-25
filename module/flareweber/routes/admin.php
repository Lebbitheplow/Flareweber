<?php

use FlareWeber\Http\Controllers\Admin\BuilderController;
use FlareWeber\Http\Controllers\Admin\CategoriesController;
use FlareWeber\Http\Controllers\Admin\ChangesController;
use FlareWeber\Http\Controllers\Admin\ContentController;
use FlareWeber\Http\Controllers\Admin\DashboardController;
use FlareWeber\Http\Controllers\Admin\DiscountsController;
use FlareWeber\Http\Controllers\Admin\FormsController;
use FlareWeber\Http\Controllers\Admin\InstallController;
use FlareWeber\Http\Controllers\Admin\MediaController;
use FlareWeber\Http\Controllers\Admin\MenusController;
use FlareWeber\Http\Controllers\Admin\OrdersController;
use FlareWeber\Http\Controllers\Admin\ProductsController;
use Illuminate\Support\Facades\Route;

// JSON API for the FlareWeber admin SPA. Mounted at /flareweber/api by the
// service provider (web middleware + admin gate). Every response is JSON.

Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
Route::get('changes', [ChangesController::class, 'index'])->name('changes');

foreach (['pages' => 'page', 'posts' => 'post'] as $path => $type) {
    Route::prefix($path)->name($path . '.')->group(function () use ($type) {
        $route = fn (string $verb, string $uri, string $action) => Route::match([$verb], $uri, [ContentController::class, $action])
            ->defaults('type', $type)->whereNumber('id')->name($action);

        $route('get', '/', 'index');
        $route('post', '/', 'store');
        $route('post', 'reorder', 'reorder');
        $route('get', '{id}', 'show');
        $route('patch', '{id}', 'update');
        $route('delete', '{id}', 'destroy');
        $route('post', '{id}/duplicate', 'duplicate');
        $route('post', '{id}/image', 'image');
    });
}

Route::controller(CategoriesController::class)->prefix('categories')->name('categories.')->whereNumber('id')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::patch('{id}', 'update')->name('update');
    Route::delete('{id}', 'destroy')->name('destroy');
});

Route::controller(MenusController::class)->prefix('menus')->name('menus.')->whereNumber(['menu', 'id'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('{menu}/items', 'store')->name('items.store');
    Route::post('{menu}/reorder', 'reorder')->name('reorder');
    Route::patch('items/{id}', 'update')->name('items.update');
    Route::delete('items/{id}', 'destroy')->name('items.destroy');
});

Route::controller(ProductsController::class)->prefix('products')->name('products.')->whereNumber(['id', 'image'])->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('{id}', 'show')->name('show');
    Route::patch('{id}', 'update')->name('update');
    Route::delete('{id}', 'destroy')->name('destroy');
    Route::post('{id}/duplicate', 'duplicate')->name('duplicate');
    Route::post('{id}/images', 'addImage')->name('images.store');
    Route::post('{id}/images/reorder', 'reorderImages')->name('images.reorder');
    Route::delete('{id}/images/{image}', 'removeImage')->name('images.destroy');
});

Route::controller(BuilderController::class)->prefix('builder')->name('builder.')->whereNumber('id')->group(function () {
    Route::get('/', 'library')->name('library');
    Route::get('templates', 'templates')->name('templates');
    Route::post('pages', 'store')->name('pages.store');
    Route::get('pages/{id}', 'show')->name('pages.show');
    Route::put('pages/{id}', 'update')->name('pages.update');
    Route::put('design', 'design')->name('design');
    Route::post('apply', 'apply')->name('apply');
    Route::post('activate', 'activate')->name('activate');
    Route::get('photos', 'searchPhotos')->middleware('throttle:60,1')->name('photos.search');
    Route::post('photos', 'importPhoto')->name('photos.import');
});

Route::get('media', [MediaController::class, 'index'])->name('media.index');
Route::post('media', [MediaController::class, 'store'])->name('media.store');
Route::delete('media/{id}', [MediaController::class, 'destroy'])->name('media.destroy');

Route::controller(InstallController::class)->group(function () {
    Route::get('templates', 'templates')->name('templates');
    Route::get('currencies', 'currencies')->name('currencies');
    Route::get('countries', 'countries')->name('countries');
    Route::get('export', 'export')->name('export');
    Route::post('import', 'import')->name('import');
});

Route::prefix('sites/{site}')->name('sites.')->whereNumber('site')->group(function () {
    Route::controller(OrdersController::class)->whereNumber('id')->group(function () {
        Route::get('orders', 'index')->name('orders.index');
        Route::get('orders.csv', 'exportCsv')->name('orders.csv');
        Route::get('orders/{id}', 'show')->name('orders.show');
        Route::patch('orders/{id}', 'update')->name('orders.update');
        Route::post('orders/{id}/refund', 'refund')->name('orders.refund');
        Route::get('customers', 'customers')->name('customers.index');
        Route::get('customers.csv', 'customersCsv')->name('customers.csv');
        Route::post('inventory/pull', 'pullInventory')->name('inventory.pull');
    });

    Route::controller(FormsController::class)->whereNumber('id')->group(function () {
        Route::get('forms', 'index')->name('forms.index');
        Route::get('forms.csv', 'exportCsv')->name('forms.csv');
        Route::patch('forms/{id}', 'update')->name('forms.update');
        Route::delete('forms/{id}', 'destroy')->name('forms.destroy');
    });

    Route::get('discounts', [DiscountsController::class, 'index'])->name('discounts.index');
    Route::post('discounts', [DiscountsController::class, 'store'])->name('discounts.store');
    Route::patch('discounts/{id}', [DiscountsController::class, 'update'])->name('discounts.update');
});
