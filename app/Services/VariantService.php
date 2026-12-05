<?php

namespace App\Services;

use App\Exceptions\CartException;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;

// Product variants (size, color...) that a shopper can pick
class VariantService
{
    // Check one active item is chosen for every active variant; return the cleaned ids
    public function validate(Product $product, array $variantItemIds): array
    {
        $variantItemIds = array_map('intval', $variantItemIds);
        $ids = [];

        foreach ($this->active($product) as $variant) {
            $chosen = $variant->product_variant_item->whereIn('id', $variantItemIds);
            if ($chosen->count() !== 1) {
                throw new CartException(
                    'variant_required',
                    "Please choose one {$variant->name} for this product.",
                    422,
                    ['variant_options' => $this->options($product)],
                );
            }
            $ids[] = $chosen->first()->id;
        }

        return $ids;
    }

    // Turn variant names like ["Size" => "M"] into variant item ids
    public function idsFromNames(Product $product, array $names): array
    {
        $names = collect($names)->mapWithKeys(fn ($item, $variant) => [mb_strtolower($variant) => mb_strtolower($item)]);
        $ids = [];

        foreach ($this->active($product) as $variant) {
            $chosen = $names->get(mb_strtolower($variant->name));
            $item = $variant->product_variant_item
                ->first(fn ($item) => mb_strtolower($item->name) === $chosen);
            if ($item) {
                $ids[] = $item->id;
            }
        }

        return $ids;
    }

    // Return the variants and items that can be picked, e.g. ["Size" => ["S", "M"]]
    public function options(Product $product): array
    {
        return $this->active($product)
            ->mapWithKeys(fn ($variant) => [$variant->name => $variant->product_variant_item->pluck('name')->all()])
            ->all();
    }

    // Return the variants a shopper can pick on a card, with the chosen ones selected and each option's photo
    // e.g. [['id' => 5, 'name' => 'color', 'is_swipe' => true, 'items' => [['id' => 7, 'name' => 'Gray', 'image' => 'uploads/..', 'selected' => true]]]]
    public function choices(Product $product, array $chosenNames = []): array
    {
        $chosen = collect($chosenNames)->mapWithKeys(fn ($item, $variant) => [mb_strtolower($variant) => mb_strtolower((string) $item)]);
        $photos = $product->productImageGalleries
            ->filter(fn ($gallery) => $gallery->name)
            ->keyBy(fn ($gallery) => mb_strtolower($gallery->name));

        return $this->active($product)->map(fn ($variant) => [
            'id' => $variant->id,
            'name' => $variant->name,
            'is_swipe' => (bool) $variant->is_swipe,
            'items' => $variant->product_variant_item->map(fn ($item) => [
                'id' => $item->id,
                'name' => $item->name,
                // Only swipe variants (e.g. color) change the photo
                'image' => $variant->is_swipe ? $photos->get(mb_strtolower($item->name))?->image : null,
                'selected' => $chosen->get(mb_strtolower($variant->name)) === mb_strtolower($item->name),
            ])->values()->all(),
        ])->values()->all();
    }

    // Load active variants with their active items
    private function active(Product $product): Collection
    {
        return $product->productVariants()
            ->where('status', 1)
            ->with(['product_variant_item' => fn ($query) => $query->where('status', 1)])
            ->get();
    }
}
