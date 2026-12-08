<?php

namespace App\Models;

use App\Services\PriceMatchService;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class CartItem extends Model
{
    protected $fillable = [
        'user_id',
        'product_id',
        'variant_item_ids',
        'quantity',
        'is_selected',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'is_selected' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    // Read "12,30" as [12, 30] and save arrays sorted as "12,30"
    protected function variantItemIds(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null || $value === ''
                ? []
                : array_map('intval', explode(',', $value)),
            set: fn (array $ids) => collect($ids)->map(fn ($id) => (int) $id)->unique()->sort()->implode(','),
        );
    }

    // Load the chosen variant items with their variant, once per item
    public function variantItems(): Collection
    {
        if (!array_key_exists('variant_items', $this->relations)) {
            $this->setRelation('variant_items', ProductVariantItem::with('productVariant')
                ->whereIn('id', $this->variant_item_ids)
                ->get());
        }

        return $this->getRelation('variant_items');
    }

    // Return the chosen variants as name => item, e.g. ["Size" => "M"]
    public function variants(): array
    {
        return $this->variantItems()
            ->mapWithKeys(fn ($item) => [$item->productVariant->name => $item->name])
            ->all();
    }

    // Price one unit from the current product price (sale price if active) plus variant prices
    public function unitPrice(): float
    {
        $product = $this->product;
        // An approved price match replaces the product price for one order
        $base = $this->matchedPrice() ?? (checkSale($product) ? $product->offer_price : $product->price);

        return (float) $base + (float) $this->variantItems()->sum('price');
    }

    // Return the shopper's approved price-match price for this product, or null
    public function matchedPrice(): ?float
    {
        return app(PriceMatchService::class)->matchedPrice($this->user_id, $this->product_id);
    }

    public function lineTotal(): float
    {
        return $this->unitPrice() * $this->quantity;
    }

    // Use the gallery image of a swipe variant (e.g. a color), else the product thumbnail
    public function imagePath(): string
    {
        foreach ($this->variantItems() as $item) {
            if ($item->productVariant->is_swipe) {
                $image = $this->product->productImageGalleries
                    ->first(fn ($gallery) => strcasecmp($gallery->name, $item->name) === 0);
                if ($image) {
                    return $image->image;
                }
            }
        }

        return $this->product->thumb_image;
    }
}
