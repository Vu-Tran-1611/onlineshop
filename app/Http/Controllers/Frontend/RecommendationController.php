<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\RecommendationSectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

// Recommendation sections loaded by the browser after the page renders.
// Each returns the section HTML, or 204 when the section should be hidden (ML service error or no results).
class RecommendationController extends Controller
{
    public function __construct(private readonly RecommendationSectionService $recommendations)
    {
    }

    // Home: "Personalized Recommendations For You" (Two-Tower)
    public function home(): JsonResponse|Response
    {
        return $this->section('frontend.sections.two-tower-recommended-for-you', 'twoTowerRecommendedProducts',
            fn () => $this->recommendations->twoTower(Auth::id()));
    }

    // Product page: "You May Also Like These Products"
    public function similar(Product $product): JsonResponse|Response
    {
        return $this->section('frontend.sections.similar-products', 'similarProducts',
            fn () => $this->recommendations->similar($product->id));
    }

    // Product page: "Continue Exploring Your Style" (ComiRec)
    public function forYou(): JsonResponse|Response
    {
        return $this->section('frontend.sections.comirec-recommended-for-you', 'comirecRecommendedProducts',
            fn () => $this->recommendations->comirec(Auth::id()));
    }

    // Cart page: "Recommended based on your cart items" (BERT4Rec)
    public function cart(): JsonResponse|Response
    {
        return $this->section('frontend.sections.bert4rec-recommended-for-you', 'bert4RecRecommendedProducts',
            fn () => $this->recommendations->bert4rec(Auth::id()));
    }

    // Render a section with its products, or hide it when loading fails or finds nothing
    private function section(string $view, string $variable, callable $load): JsonResponse|Response
    {
        try {
            /** @var Collection $products */
            $products = $load();
        } catch (Throwable $e) {
            Log::warning('Recommendation section failed', ['view' => $view, 'error' => $e->getMessage()]);
            return response()->noContent();
        }

        if ($products->isEmpty()) {
            return response()->noContent();
        }

        return response()->json(['html' => view($view, [$variable => $products])->render()]);
    }
}
