<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ShippingLabelController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::post('shipping-labels', [ShippingLabelController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('shipping-labels.store');
    Route::get('shipping-labels/{shippingLabel}/pdf', [ShippingLabelController::class, 'pdf'])->name('shipping-labels.pdf');
});

require __DIR__.'/settings.php';
