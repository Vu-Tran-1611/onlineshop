<?php

namespace App\Http\Controllers\Api\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\ProductRestockRequest;
use App\Models\Product;
use App\Services\Ai\ProductAvailabilityService;
use App\Services\Ai\ProductRestockService;
use Illuminate\Http\JsonResponse;

// When will a product be back in stock? Returns current stock and the next scheduled delivery
class ProductRestockController extends Controller
{
    public function __construct(
        private readonly ProductAvailabilityService $availability,
        private readonly ProductRestockService $restocks,
    ) {
    }

    public function show(ProductRestockRequest $request): JsonResponse
    {
        $productId = $request->validated('product_id') ? (int) $request->validated('product_id') : null;
        $name = $request->validated('name');
        $quantity = $request->validated('quantity') ? (int) $request->validated('quantity') : null;
        $limit = (int) $request->validated('limit', 5);

        if ($productId) {
            $products = Product::where('status', 1)->where('is_approved', 1)->whereKey($productId)->get();
            $matchType = $products->isEmpty() ? ProductAvailabilityService::MATCH_NONE : ProductAvailabilityService::MATCH_EXACT;
        } else {
            // Same name lookup as the availability API: exact first, then Meilisearch partial matches
            $result = $this->availability->findByName($name, $limit);
            $products = $result['products'];
            $matchType = $result['match_type'];
        }

        return response()->json([
            'success' => true,
            'query' => array_filter(['product_id' => $productId, 'name' => $name, 'quantity' => $quantity,
                'limit' => $productId ? null : $limit]),
            'found' => $products->isNotEmpty(),
            'match_type' => $matchType,
            'count' => $products->count(),
            'data' => $this->restocks->describe($products, $quantity),
        ]);
    }
}
