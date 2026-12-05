<?php

namespace App\Services\Ai;

use App\Models\ProductRestock;
use Illuminate\Support\Collection;

// Restock answers for products: current stock and the next scheduled delivery
class ProductRestockService
{
    public const NO_RESTOCK = 'No restock is scheduled for this product.';

    // Stock at or below this is shown as "Only N left"
    public const LOW_STOCK = 10;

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

    // Return a short stock line per product id for the chat cards, e.g. ['text' => 'Only 4 left', 'tone' => 'low']
    public function stockLabels(Collection $products): array
    {
        $next = $this->nextRestocks($products->pluck('id')->all());

        return $products->mapWithKeys(function ($product) use ($next) {
            $stock = (int) $product->qty;
            $date = $next->get($product->id)?->expected_date->format('M j, Y');

            [$text, $tone] = match (true) {
                $stock <= 0 => [$date ? "Out of stock · back {$date}" : 'Out of stock · no restock scheduled', 'out'],
                $stock <= self::LOW_STOCK => ["Only {$stock} left" . ($date ? " · more arriving {$date}" : ''), 'low'],
                default => ["{$stock} in stock", 'in'],
            };

            return [$product->id => ['text' => $text, 'tone' => $tone]];
        })->all();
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
