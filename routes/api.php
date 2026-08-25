<?php

use App\Http\Controllers\StockController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ReservationController;

Route::post(
    '/warehouses/{warehouse}/stock',
    [StockController::class, 'store']
);

Route::get(
    '/warehouses/{warehouse}/products/{product}/stock',
    [StockController::class, 'show']
);

Route::post(
    '/reservations',
    [ReservationController::class, 'store']
);

Route::post(
    '/reservations/{reservation}/confirm',
    [ReservationController::class, 'confirm']
);

