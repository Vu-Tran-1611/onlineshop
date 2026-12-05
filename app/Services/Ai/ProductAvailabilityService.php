<?php

namespace App\Services\Ai;

use App\Models\Product;
use App\Services\Search\ProductSearchIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;


class ProductAvailabilityService
{
    public const MATCH_EXACT = 'exact';
    public const MATCH_PARTIAL = 'partial';
    public const MATCH_NONE = 'none';

    public function __construct(private readonly ProductSearchIndex $searchIndex)
    {
    }


    public function findByName(string $name, int $limit = 5): array
    {
        $name = trim($name);

        $exact = $this->baseQuery()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->limit($limit)
            ->get();

        if ($exact->isNotEmpty()) {
            return ['match_type' => self::MATCH_EXACT, 'products' => $exact];
        }

        $partial = $this->searchIndex->enabled()
            ? $this->searchPartial($name, $limit)
            : $this->likePartial($name, $limit);

        return [
            'match_type' => $partial->isNotEmpty() ? self::MATCH_PARTIAL : self::MATCH_NONE,
            'products' => $partial,
        ];
    }


    // Find one active product by id, in the same shape as findByName
    public function findById(int $id): array
    {
        $products = $this->baseQuery()->whereKey($id)->get();

        return [
            'match_type' => $products->isNotEmpty() ? self::MATCH_EXACT : self::MATCH_NONE,
            'products' => $products,
        ];
    }

    // Find partial matches with Meilisearch (typo and plural tolerant), most relevant first
    private function searchPartial(string $name, int $limit): Collection
    {
        try {
            // Keywords only, and every word must match, so unrelated products are left out
            $ids = $this->searchIndex->ids($name, limit: $limit, matchingStrategy: 'all');
        } catch (Throwable $e) {
            Log::warning('Availability search failed, using database search', ['error' => $e->getMessage()]);

            return $this->likePartial($name, $limit);
        }

        return $this->baseQuery()
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (Product $product) => array_search($product->id, $ids))
            ->values();
    }

    // Find partial matches whose name contains the text, shortest names first
    private function likePartial(string $name, int $limit): Collection
    {
        return $this->baseQuery()
            ->where('name', 'like', '%' . $this->escapeLike($name) . '%')
            ->orderByRaw('CHAR_LENGTH(name)')
            ->limit($limit)
            ->get();
    }

    private function baseQuery(): Builder
    {
        return Product::query()
            ->select([
                'id',
                'name',
                'slug',
                'qty',
                'price',
                'offer_price',
                'offer_start_price',
                'offer_end_price',
            ])
            ->where('status', 1)
            ->where('is_approved', 1);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
