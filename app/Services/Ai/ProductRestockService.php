<?php

namespace App\Services\Ai;

use App\Models\ProductRestock;
use Illuminate\Support\Collection;

// Restock answers for products: current stock and the next scheduled delivery
class ProductRestockService
{
    public const NO_RESTOCK = 'No restock is scheduled for this product.';

    // Describe each product's stock and next delivery; $requested is how many the shopper wants
    public function describe(Collection $products, ?int $requested): array
    {
        $next = $this->nextRestocks($products->pluck('id')->all());

        return $products->map(function ($product) use ($next, $requested) {
            $restock = $next->get($product->id);
            $stock = (int) $product->qty;

            return [
                'product_id' => $product->id,
                'name' => $product->name,
                'current_stock' => $stock,
                'in_stock' => $stock > 0,
                'requested_quantity' => $requested,
                'enough_in_stock' => $requested ? $stock >= $requested : null,
                'restock' => $restock ? [
                    'expected_date' => $restock->expected_date->toDateString(),
                    'quantity' => $restock->quantity,
                ] : null,
                // Only answerable when the shopper asked for a quantity and a delivery is scheduled
                'enough_after_restock' => $requested && $restock ? $stock + $restock->quantity >= $requested : null,
                'message' => $restock ? null : self::NO_RESTOCK,
                'url' => productUrl($product->slug),
            ];
        })->values()->all();
    }

    // Return the next scheduled delivery from today on for each product, keyed by product id
    private function nextRestocks(array $productIds): Collection
    {
        return ProductRestock::whereIn('product_id', $productIds)
            ->where('status', ProductRestock::SCHEDULED)
            ->whereDate('expected_date', '>=', today())
            ->orderBy('expected_date')
            ->get()
            ->unique('product_id')
            ->keyBy('product_id');
    }
}
