<?php

namespace App\Http\Controllers\Api\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\ProductAvailabilityRequest;
use App\Http\Resources\Ai\ProductAvailabilityResource;
use App\Services\Ai\ProductAvailabilityService;
use Illuminate\Http\JsonResponse;

class ProductAvailabilityController extends Controller
{
    public function __construct(private readonly ProductAvailabilityService $availabilityService)
    {
    }

    /**
     * Return stock quantity and price for a product id, or for products matching a name.
     */
    public function show(ProductAvailabilityRequest $request): JsonResponse
    {
        $productId = $request->validated('product_id') ? (int) $request->validated('product_id') : null;
        $name = $request->validated('name');
        $quantity = $request->validated('quantity') ? (int) $request->validated('quantity') : null;
        $limit = (int) $request->validated('limit', 5);

        $result = $productId
            ? $this->availabilityService->findById($productId)
            : $this->availabilityService->findByName($name, $limit);
        $products = $result['products'];

        return response()->json([
            'success' => true,
            'query' => array_filter(['product_id' => $productId, 'name' => $name, 'quantity' => $quantity,
                'limit' => $productId ? null : $limit]),
            'found' => $products->isNotEmpty(),
            'match_type' => $result['match_type'],
            'count' => $products->count(),
            'data' => ProductAvailabilityResource::collection($products)->resolve($request),
        ]);
    }
}
