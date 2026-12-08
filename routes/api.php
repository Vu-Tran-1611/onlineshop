<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Ai\ProductSearchController;
use App\Http\Controllers\Api\Ai\ProductAvailabilityController;
use App\Http\Controllers\Api\Ai\CatalogFilterController;
use App\Http\Controllers\Api\Ai\CartController;
use App\Http\Controllers\Api\Ai\CartTokenController;
use App\Http\Controllers\Api\Ai\ProductDetailsController;
use App\Http\Controllers\Api\Ai\ProductRestockController;
use App\Http\Controllers\Api\Ai\PriceMatchController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('ai/products')->group(function () {
    Route::match(['GET', 'POST'], '/search', [ProductSearchController::class, 'search']);
    Route::match(['GET', 'POST'], '/availability', [ProductAvailabilityController::class, 'show']);
    Route::match(['GET', 'POST'], '/details', [ProductDetailsController::class, 'show']);
    Route::match(['GET', 'POST'], '/restock', [ProductRestockController::class, 'show']);
});

Route::get('ai/catalog/filters', [CatalogFilterController::class, 'index']);

Route::post('ai/cart/token', [CartTokenController::class, 'store'])->middleware('throttle:5,1');

// Uses the same per-message shopper token as the cart agent
Route::post('ai/price-match', [PriceMatchController::class, 'store'])
    ->middleware(['auth:sanctum', 'abilities:cart', 'throttle:20,1']);

Route::prefix('ai/cart')->middleware(['auth:sanctum', 'abilities:cart'])->group(function () {
    Route::get('/', [CartController::class, 'index']);
    Route::post('/items', [CartController::class, 'store']);
    Route::patch('/items/{cartItemId}', [CartController::class, 'update'])->whereNumber('cartItemId');
    Route::delete('/items/{cartItemId}', [CartController::class, 'destroy'])->whereNumber('cartItemId');
});
