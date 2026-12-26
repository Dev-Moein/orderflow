<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PublicLogoController;
use App\Http\Controllers\PublicOrderController;
use App\Http\Controllers\ShopController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    try {
        DB::connection()->getPdo();
    } catch (\Throwable) {
        return response()->json([
            'status' => 'error',
            'app' => config('app.name'),
        ], 503);
    }

    return response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
    ]);
});

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:register');

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login');

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/user', [AuthController::class, 'user']);
    });
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index']);

    Route::get('/shop', [ShopController::class, 'show']);
    Route::put('/shop', [ShopController::class, 'update']);
    Route::post('/shop/logo', [ShopController::class, 'uploadLogo']);
    Route::delete('/shop/logo', [ShopController::class, 'deleteLogo']);

    Route::get('/customers', [CustomerController::class, 'index']);
    Route::post('/customers', [CustomerController::class, 'store']);
    Route::get('/customers/{id}', [CustomerController::class, 'show'])->whereNumber('id');
    Route::put('/customers/{id}', [CustomerController::class, 'update'])->whereNumber('id');
    Route::delete('/customers/{id}', [CustomerController::class, 'destroy'])->whereNumber('id');
    Route::post('/customers/{id}/restore', [CustomerController::class, 'restore'])->whereNumber('id');

    Route::get('/products', [ProductController::class, 'index']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::get('/products/{id}', [ProductController::class, 'show'])->whereNumber('id');
    Route::put('/products/{id}', [ProductController::class, 'update'])->whereNumber('id');
    Route::delete('/products/{id}', [ProductController::class, 'destroy'])->whereNumber('id');
    Route::post('/products/{id}/restore', [ProductController::class, 'restore'])->whereNumber('id');

    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders/parse-text', [OrderController::class, 'parseText'])
        ->middleware('throttle:ai-parse');
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/{id}', [OrderController::class, 'show'])->whereNumber('id');
    Route::patch('/orders/{id}/status', [OrderController::class, 'updateStatus'])->whereNumber('id');
    Route::patch('/orders/{id}/tracking', [OrderController::class, 'updateTracking'])->whereNumber('id');
});

Route::get('/public/orders/{public_token}', [PublicOrderController::class, 'show'])
    ->where('public_token', '[A-Za-z0-9_-]{16,64}')
    ->middleware('throttle:public-tracking');

Route::get('/public/logos/{filename}', [PublicLogoController::class, 'show'])
    ->where('filename', '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}\.(?:jpg|jpeg|png|webp)')
    ->middleware('throttle:public-tracking');
