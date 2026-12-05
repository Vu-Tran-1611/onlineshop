<?php

namespace App\Services\Ai;

use App\Models\Product;
use App\Models\ProductRestock;
use Illuminate\Support\Collection;

// Restock answers for products: current stock and the next scheduled delivery
class ProductRestockService
{
    public const NO_RESTOCK = 'No restock is scheduled for this product.';

    // Stock at or below this is shown as "Only N left"
    public const LOW_STOCK = 10;

    // Next delivery per product id, loaded once per request (the service is scoped)
    private ?Collection $upcoming = null;

    // Describe each product's stock and next delivery; $requested is how many the shopper wants
    public function describe(Collection $products, ?int $requested): array
    {
        return $products->map(function ($product) use ($requested) {
            $restock = $this->upcoming()->get($product->id);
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

    // Return a short stock line per product id for cards, e.g. [5 => ['text' => 'Only 4 left', 'tone' => 'low']]
    public function stockLabels(Collection $products): array
    {
        return $products->mapWithKeys(fn ($product) => [$product->id => $this->label($product)])->all();
    }

    // Return one product's stock line: in stock, low stock (with the next delivery) or out of stock
    public function label(Product $product): array
    {
        $stock = (int) $product->qty;
        $date = $this->upcoming()->get($product->id)?->expected_date->format('M j, Y');

        [$text, $tone] = match (true) {
            $stock <= 0 => [$date ? "Out of stock · back {$date}" : 'Out of stock · no restock scheduled', 'out'],
            $stock <= self::LOW_STOCK => ["Only {$stock} left" . ($date ? " · more arriving {$date}" : ''), 'low'],
            default => ["{$stock} in stock", 'in'],
        };

        return ['text' => $text, 'tone' => $tone];
    }

    // Return the next scheduled delivery from today on for each product, keyed by product id
    private function upcoming(): Collection
    {
        return $this->upcoming ??= ProductRestock::where('status', ProductRestock::SCHEDULED)
            ->whereDate('expected_date', '>=', today())
            ->orderBy('expected_date')
            ->get()
            ->unique('product_id')
            ->keyBy('product_id');
    }
}
