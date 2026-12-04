<?php

namespace App\Http\Controllers\Api\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\ProductDetailsRequest;
use App\Http\Resources\Ai\ProductDetailsResource;
use App\Models\Product;
use App\Services\Ai\ProductAvailabilityService;
use Illuminate\Http\JsonResponse;

// Return product details (brand, category, prices, image) by id or name, e.g. for a price-match agent
class ProductDetailsController extends Controller
{
    public function __construct(private readonly ProductAvailabilityService $availabilityService)
    {
    }

    public function show(ProductDetailsRequest $request): JsonResponse
    {
        $productId = $request->validated('product_id') ? (int) $request->validated('product_id') : null;
        $name = $request->validated('name');
        $limit = (int) $request->validated('limit', 5);

        if ($productId) {
            $ids = [$productId];
            $matchType = ProductAvailabilityService::MATCH_EXACT;
        } else {
            // Reuse the name lookup: exact name first, then Meilisearch partial matches
            $result = $this->availabilityService->findByName($name, $limit);
            $ids = $result['products']->pluck('id')->all();
            $matchType = $result['match_type'];
        }

        $products = Product::with(['brand:id,name', 'category:id,name', 'subCategory:id,name'])
            ->where('status', 1)
            ->where('is_approved', 1)
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (Product $product) => array_search($product->id, $ids))
            ->values();

        if ($products->isEmpty()) {
            $matchType = ProductAvailabilityService::MATCH_NONE;
        }

        return response()->json([
            'success' => true,
            'query' => array_filter(['product_id' => $productId, 'name' => $name, 'limit' => $productId ? null : $limit]),
            'found' => $products->isNotEmpty(),
            'match_type' => $matchType,
            'count' => $products->count(),
            'data' => ProductDetailsResource::collection($products)->resolve($request),
        ]);
    }
}
