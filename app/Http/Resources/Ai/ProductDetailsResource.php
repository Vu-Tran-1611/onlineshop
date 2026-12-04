<?php

namespace App\Http\Resources\Ai;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Describe a product for price comparison: name, brand, category, prices and image
class ProductDetailsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isOnSale = checkSale($this->resource);

        return [
            'product_id' => $this->id,
            'name' => $this->name,
            'brand' => $this->brand?->name,
            'category' => $this->category?->name,
            'subcategory' => $this->subCategory?->name,
            'sku' => $this->sku,
            'price' => (float) $this->price,
            'offer_price' => $this->offer_price !== null ? (float) $this->offer_price : null,
            'is_on_sale' => $isOnSale,
            'current_price' => (float) ($isOnSale ? $this->offer_price : $this->price),
            'qty' => (int) $this->qty,
            'in_stock' => $this->qty > 0,
            'image_url' => $this->imageUrl($this->thumb_image),
            'url' => productUrl($this->slug),
        ];
    }

    // Turn a stored image path into a full URL, encoding spaces and other characters in the file name
    private function imageUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        if (preg_match('#^https?://#', $path)) {
            return $path;
        }

        return asset(implode('/', array_map('rawurlencode', explode('/', $path))));
    }
}
