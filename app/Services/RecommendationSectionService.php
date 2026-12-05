<?php

namespace App\Services;

use App\Models\Product;
use App\Models\UserProductInteraction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

// Products for the recommendation sections, loaded after the page so pages never wait for the ML service
class RecommendationSectionService
{
    // Interactions each personal model learns from (same as before the sections were lazy-loaded)
    public const TWO_TOWER = ['click', 'wishlist_add', 'cart_add', 'R5', 'R4', 'R3'];
    public const COMIREC = [UserProductInteraction::R5, UserProductInteraction::WISHLIST_ADD];
    public const BERT4REC = [UserProductInteraction::CART_ADD];

    // Personal results change with each new interaction, so they are cached per interaction history
    private const PERSONAL_MINUTES = 15;

    // Similar products depend only on the product
    private const SIMILAR_MINUTES = 60 * 24;

    public function __construct(private readonly RecommendationApiService $api)
    {
    }

    // Check the user has interactions a personal model can use
    public function hasInteractions(?int $userId, array $types): bool
    {
        return $userId !== null && UserProductInteraction::where('user_id', $userId)
            ->whereIn('interaction_type', $types)
            ->exists();
    }

    // "Personalized Recommendations For You" on the home page
    public function twoTower(int $userId): Collection
    {
        return $this->personal($userId, self::TWO_TOWER, 'twotower', 10);
    }

    // "Continue Exploring Your Style" on the product page
    public function comirec(int $userId): Collection
    {
        return $this->personal($userId, self::COMIREC, 'comirec', 20);
    }

    // "Recommended based on your cart items" on the cart page
    public function bert4rec(int $userId): Collection
    {
        return $this->personal($userId, self::BERT4REC, 'bert4rec', 20);
    }

    // "You May Also Like These Products" on the product page
    public function similar(int $productId): Collection
    {
        $ids = Cache::remember("rec:similar:{$productId}", now()->addMinutes(self::SIMILAR_MINUTES),
            fn () => $this->api->getRecommendations($productId, 'similar_products', 10)['recommendations']);

        return $this->products($ids);
    }

    // Call a personal model, cached for the user's current interaction history
    private function personal(int $userId, array $types, string $model, int $topK): Collection
    {
        $interactions = $this->interactions($userId, $types);
        if (empty($interactions)) {
            return collect();
        }

        $key = "rec:{$model}:{$userId}:" . md5(json_encode($interactions));
        $ids = Cache::remember($key, now()->addMinutes(self::PERSONAL_MINUTES),
            fn () => $this->api->getUserRecentRecommendations($userId, $interactions, $model, $topK)['recommendations']);

        return $this->products($ids);
    }

    // Return the user's interactions, newest first, in the shape the ML service expects
    private function interactions(int $userId, array $types): array
    {
        return UserProductInteraction::where('user_id', $userId)
            ->whereIn('interaction_type', $types)
            ->orderBy('created_at', 'desc')
            ->with('product:id,sub_category_id')
            ->get()
            ->map(fn ($interaction) => [
                'product_id' => $interaction->product_id,
                'category_id' => $interaction->product?->sub_category_id,
                // Ratings are stored as "R5" but the R5 constant is "r5"; the ML service only accepts "R5"
                'interaction_type' => preg_match('/^r\d$/i', $interaction->interaction_type)
                    ? strtoupper($interaction->interaction_type)
                    : $interaction->interaction_type,
            ])
            ->toArray();
    }

    // Load active products in the order the model ranked them
    private function products(array $ids): Collection
    {
        return Product::whereIn('id', $ids)
            ->where('status', 1)
            ->where('is_approved', 1)
            ->get()
            ->sortBy(fn (Product $product) => array_search($product->id, $ids))
            ->values();
    }
}
