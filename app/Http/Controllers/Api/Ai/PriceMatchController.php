<?php

namespace App\Http\Controllers\Api\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\PriceMatchRequest;
use App\Models\Product;
use App\Services\PriceMatchService;
use Illuminate\Http\JsonResponse;

// Let the price match agent ask the store to match a competitor's price for the token owner
class PriceMatchController extends Controller
{
    public function __construct(private readonly PriceMatchService $priceMatches)
    {
    }

    // Decide a price-match request with the store rules and return what to tell the shopper
    public function store(PriceMatchRequest $request): JsonResponse
    {
        $user = $request->user();
        if ($user->role !== 'user') {
            return response()->json(['success' => false, 'message' => 'Only shoppers can request a price match.'], 403);
        }

        // Only the fields that passed PriceMatchRequest's rules
        $data = $request->validated();
        $product = Product::find($data['product_id']);
        if (!$product) {
            return response()->json(['success' => false, 'message' => 'Product not found.'], 404);
        }

        return response()->json(['success' => true] + $this->priceMatches->decide($user, $product, $data));
    }
}
