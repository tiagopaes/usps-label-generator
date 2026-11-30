<?php

use App\Http\Controllers\ShippingLabelController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::post('shipping-labels', [ShippingLabelController::class, 'store'])->name('shipping-labels.store');
});

require __DIR__.'/settings.php';
