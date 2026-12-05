<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductRestock;
use Illuminate\Database\Seeder;

// Demo stock and deliveries for the restock API (CMPSC 441, Arjun's check_restock_date tool); safe to run again
class RestockDemoSeeder extends Seeder
{
    // name => [stock now, deliveries as [expected date, quantity, status]]
    private const PRODUCTS = [
        // Out of stock, coming back after January
        'Apple iPhone 16 Pro Max Smartphone' => [0, [['2027-01-20', 40, ProductRestock::SCHEDULED]]],
        // Low stock with a delivery on the way
        'Takis Fuego Rolled Tortilla Chips' => [4, [['2026-12-18', 100, ProductRestock::SCHEDULED]]],
        "Lay's Sour Cream & Onion Potato Chips" => [6, [['2027-01-08', 120, ProductRestock::SCHEDULED]]],
        // Out of stock with no restock: its only delivery was cancelled
        'Samsung Galaxy S25 Ultra Smartphone' => [0, [['2027-01-05', 30, ProductRestock::CANCELLED]]],
    ];

    public function run(): void
    {
        foreach (self::PRODUCTS as $name => [$stock, $deliveries]) {
            $product = Product::where('name', $name)->first();
            if (!$product) {
                $this->command?->warn("Product not found: {$name}");
                continue;
            }

            // Save through the model so the search index gets the new stock too
            $product->qty = $stock;
            $product->save();

            foreach ($deliveries as [$date, $quantity, $status]) {
                ProductRestock::updateOrCreate(
                    ['product_id' => $product->id, 'expected_date' => $date],
                    ['quantity' => $quantity, 'status' => $status],
                );
            }
        }
    }
}
