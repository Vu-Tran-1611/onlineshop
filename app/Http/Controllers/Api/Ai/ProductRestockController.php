<?php

namespace App\Http\Controllers\Api\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\ProductRestockRequest;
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

        // Same lookup as the availability API: by id, or exact name first, then Meilisearch partial matches
        $result = $productId ? $this->availability->findById($productId) : $this->availability->findByName($name, $limit);
        $products = $result['products'];
        $matchType = $result['match_type'];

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
