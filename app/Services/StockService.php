<?php

namespace App\Services;

use App\Exceptions\CartException;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

// Check and reduce product stock for carts and orders
class StockService
{
    // Check one product has enough stock for a quantity (adding to or changing a cart row)
    public function check(Product $product, int $quantity): void
    {
        if ($quantity < 1) {
            throw new CartException('invalid_quantity', 'Quantity must be at least 1.');
        }
        if ($quantity > $product->qty) {
            throw new CartException(
                'not_enough_stock',
                "Only {$product->qty} left in stock.",
                422,
                ['available_qty' => (int) $product->qty],
            );
        }
    }

    // Check there is enough stock for cart items, without reducing it (e.g. before paying by card)
    public function checkItems(Collection $items): void
    {
        $this->shortage($items, Product::whereIn('id', $items->pluck('product_id'))->get()->keyBy('id'));
    }

    // Reduce stock for ordered items; call inside a DB transaction.
    // Locks the product rows so two orders cannot sell the same last units.
    // Paid orders ($allowShortage) are never refused: stock only goes down to 0 and the shortage is logged.
    public function take(Collection $items, bool $allowShortage = false): void
    {
        $products = Product::whereIn('id', $items->pluck('product_id'))->lockForUpdate()->get()->keyBy('id');

        try {
            $this->shortage($items, $products);
        } catch (CartException $e) {
            if (!$allowShortage) {
                throw $e;
            }
            Log::warning('Paid order is short of stock', ['message' => $e->getMessage()]);
        }

        foreach ($items->groupBy('product_id') as $productId => $rows) {
            $product = $products->get($productId);
            if ($product) {
                $product->decrement('qty', min((int) $rows->sum('quantity'), max((int) $product->qty, 0)));
            }
        }
    }

    // Throw when a product is gone or has fewer units than all its cart rows together need
    private function shortage(Collection $items, Collection $products): void
    {
        foreach ($items->groupBy('product_id') as $productId => $rows) {
            $product = $products->get($productId);
            $needed = (int) $rows->sum('quantity');
            if (!$product || !$product->status || !$product->is_approved) {
                throw new CartException('product_unavailable', 'A product in your order is no longer available. Please remove it from your cart.', 404);
            }
            if ($needed > $product->qty) {
                throw new CartException(
                    'not_enough_stock',
                    "Only {$product->qty} {$product->name} left in stock. Please lower the quantity in your cart.",
                    422,
                    ['available_qty' => (int) $product->qty],
                );
            }
        }
    }
}
