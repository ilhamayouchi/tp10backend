<?php

use App\Http\Controllers\API\CategoryController;
use App\Http\Controllers\API\ClientController;
use App\Http\Controllers\API\OrderController;
use App\Http\Controllers\API\ProductController;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\API\AuthController;
use App\Models\{Product, Order};

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:5,1,register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1,login');
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

Route::apiResource('categories', CategoryController::class)->only(['index', 'show']);
Route::apiResource('products', ProductController::class)->only(['index', 'show']);

Route::middleware('auth:sanctum')->group(function () {
    Route::middleware('abilities:admin:write')->group(function () {
        Route::post('products', [ProductController::class, 'store'])->can('create', Product::class);
        Route::match(['put','patch'], 'products/{product}', [ProductController::class, 'update'])->can('update', 'product');
        Route::delete('products/{product}', [ProductController::class, 'destroy'])->can('delete', 'product');
        Route::middleware('can:admin-only')->group(function () {
            Route::apiResource('clients', ClientController::class);
            Route::apiResource('categories', CategoryController::class)->except(['index', 'show']);
        });
    });
    Route::get('orders', [OrderController::class, 'index'])->middleware('abilities:order:view');
    Route::get('orders/{order}', [OrderController::class, 'show'])->middleware('abilities:order:view')->can('view', 'order');
    Route::post('orders', [OrderController::class, 'store'])->middleware('abilities:order:create')->can('create', Order::class);
    Route::put('orders/{order}', [OrderController::class, 'update'])->middleware('abilities:order:update')->can('update', 'order');
});
