<?php

use App\Modules\Ordering\Http\Controllers\OrderStatusController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::customer(function (): void {
    Route::get('/checkout', fn (string $event) => view('ordering::checkout', ['event' => $event]))->name('checkout');
    Route::get('/order', OrderStatusController::class)->name('order.show');
});
