<?php

namespace App\Services;

use App\Exceptions\CartException;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ShopProfile;
use App\Models\User;
use App\Models\UserProductInteraction;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

// Keep all cart rules in one place for the website and the AI cart API
class CartService
{
    // Return the user's cart items, oldest first
    public function items(User $user): Collection
    {
        return CartItem::with('product.productImageGalleries')
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->get();
    }

    // Return only the items ticked for checkout
    public function selectedItems(User $user): Collection
    {
        return $this->items($user)->where('is_selected', true)->values();
    }

    // Return the shops that sell the given items, once each (the cart page groups items by shop)
    public function vendors(Collection $items): array
    {
        return ShopProfile::whereIn('id', $items->pluck('product.shop_profile_id')->unique())->get()->toArray();
    }

    public function totalQuantity(User $user): int
    {
        return (int) CartItem::where('user_id', $user->id)->sum('quantity');
    }

    public function subtotal(Collection $items): float
    {
        return (float) $items->sum(fn (CartItem $item) => $item->lineTotal());
    }

    // Find one of the user's items or fail with 404
    public function find(User $user, int $cartItemId): CartItem
    {
        $item = CartItem::with('product.productImageGalleries')
            ->where('user_id', $user->id)
            ->find($cartItemId);

        if (!$item) {
            throw new CartException('item_not_found', 'This item is not in your cart.', 404);
        }

        return $item;
    }

    // Add a product, or raise the quantity when the same product and variants are already in the cart
    public function add(User $user, Product $product, int $quantity, array $variantItemIds = []): CartItem
    {
        if (!$product->status || !$product->is_approved) {
            throw new CartException('product_unavailable', 'This product is not available.', 404);
        }

        $variantItemIds = $this->checkVariants($product, $variantItemIds);

        $item = CartItem::where('user_id', $user->id)
            ->where('product_id', $product->id)
            ->where('variant_item_ids', collect($variantItemIds)->sort()->implode(','))
            ->first()
            ?? new CartItem([
                'user_id' => $user->id,
                'product_id' => $product->id,
                'variant_item_ids' => $variantItemIds,
            ]);

        $newQuantity = ($item->exists ? $item->quantity : 0) + $quantity;
        $this->checkStock($product, $newQuantity);

        $item->quantity = $newQuantity;
        $item->save();

        // Record the add so BERT4Rec recommendations learn from it
        UserProductInteraction::create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'interaction_type' => UserProductInteraction::CART_ADD,
        ]);

        return $item->load('product.productImageGalleries');
    }

    // Set an item's quantity (used by the + / - buttons on the cart page)
    public function setQuantity(User $user, int $cartItemId, int $quantity): CartItem
    {
        $item = $this->find($user, $cartItemId);
        $this->checkStock($item->product, $quantity);
        $item->update(['quantity' => $quantity]);

        return $item;
    }

    // Lower an item's quantity, or delete it when quantity is empty or not less than it; return null when deleted
    public function remove(User $user, int $cartItemId, ?int $quantity = null): ?CartItem
    {
        $item = $this->find($user, $cartItemId);

        if ($quantity === null || $quantity >= $item->quantity) {
            $item->delete();
            return null;
        }

        $item->update(['quantity' => $item->quantity - $quantity]);

        return $item;
    }

    // Tick exactly the given items for checkout (all items when $ids is null)
    public function select(User $user, ?array $ids): void
    {
        CartItem::where('user_id', $user->id)->update(['is_selected' => false]);

        $query = CartItem::where('user_id', $user->id);
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }
        $query->update(['is_selected' => true]);
    }

    // Untick everything and drop the coupon (when the cart page opens)
    public function resetCheckout(User $user): void
    {
        CartItem::where('user_id', $user->id)->update(['is_selected' => false]);
        session()->forget($this->couponKey($user));
    }

    // Check there is enough stock for the items, without reducing it (e.g. before paying by card)
    public function checkStockFor(Collection $items): void
    {
        $this->stockShortage($items, Product::whereIn('id', $items->pluck('product_id'))->get()->keyBy('id'));
    }

    // Reduce stock for ordered items; call inside a DB transaction.
    // Locks the product rows so two orders cannot sell the same last units.
    // Paid orders ($allowShortage) are never refused: stock only goes down to 0 and the shortage is logged.
    public function takeStock(Collection $items, bool $allowShortage = false): void
    {
        $products = Product::whereIn('id', $items->pluck('product_id'))->lockForUpdate()->get()->keyBy('id');

        try {
            $this->stockShortage($items, $products);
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
    private function stockShortage(Collection $items, Collection $products): void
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

    // Delete the paid items and the coupon after an order is placed
    public function clearSelected(User $user): void
    {
        CartItem::where('user_id', $user->id)->where('is_selected', true)->delete();
        session()->forget($this->couponKey($user));
    }

    // Apply a coupon code to the selected items; return the coupon
    public function applyCoupon(User $user, string $code): Coupon
    {
        $coupon = Coupon::where('code', $code)->first();

        if (!$coupon) {
            throw new CartException('coupon_invalid', 'Sorry :(( Your Coupon Is Invalid');
        }
        if (!$coupon->status) {
            throw new CartException('coupon_inactive', 'Sorry :(( Your Coupon Is Not Available');
        }
        if (!Carbon::now()->between($coupon->start_date, $coupon->end_date)) {
            throw new CartException('coupon_expired', 'Sorry :(( Your Coupon Is Expired');
        }
        if ($this->coupon($user)?->id === $coupon->id) {
            throw new CartException('coupon_applied', 'Sorry :(( Your Coupon was applied');
        }

        session()->put($this->couponKey($user), $coupon->id);

        return $coupon;
    }

    public function coupon(User $user): ?Coupon
    {
        $couponId = session()->get($this->couponKey($user));

        return $couponId ? Coupon::find($couponId) : null;
    }

    // Return the coupon discount label, e.g. "-5%" or "-10"
    public function couponLabel(Coupon $coupon): string
    {
        return $coupon->discount_type === 'percentage' ? "-{$coupon->discount}%" : "-{$coupon->discount}";
    }

    // Return the subtotal after the coupon, never below 0
    public function total(User $user, float $subtotal): float
    {
        $coupon = $this->coupon($user);
        if (!$coupon) {
            return $subtotal;
        }

        $discount = $coupon->discount_type === 'percentage'
            ? $subtotal * $coupon->discount / 100
            : (float) $coupon->discount;

        return round(max($subtotal - $discount, 0), 2);
    }

    // Find active products by name: exact match first, then partial
    public function findProductsByName(string $name, int $limit = 5): Collection
    {
        $query = fn () => Product::where('status', 1)->where('is_approved', 1);

        $exact = $query()->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->limit($limit)->get();
        if ($exact->isNotEmpty()) {
            return $exact;
        }

        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($name)) . '%';

        return $query()->where('name', 'like', $like)->orderByRaw('CHAR_LENGTH(name)')->limit($limit)->get();
    }

    // Turn variant names like ["Size" => "M"] into variant item ids
    public function variantIdsFromNames(Product $product, array $names): array
    {
        $names = collect($names)->mapWithKeys(fn ($item, $variant) => [mb_strtolower($variant) => mb_strtolower($item)]);
        $ids = [];

        foreach ($this->activeVariants($product) as $variant) {
            $chosen = $names->get(mb_strtolower($variant->name));
            $item = $variant->product_variant_item
                ->first(fn ($item) => mb_strtolower($item->name) === $chosen);
            if ($item) {
                $ids[] = $item->id;
            }
        }

        return $ids;
    }

    // Return the product's variants and items that can be picked, e.g. ["Size" => ["S", "M"]]
    public function variantOptions(Product $product): array
    {
        return $this->activeVariants($product)
            ->mapWithKeys(fn ($variant) => [$variant->name => $variant->product_variant_item->pluck('name')->all()])
            ->all();
    }

    // Check one active item is chosen for every active variant; return the cleaned ids
    private function checkVariants(Product $product, array $variantItemIds): array
    {
        $variantItemIds = array_map('intval', $variantItemIds);
        $ids = [];

        foreach ($this->activeVariants($product) as $variant) {
            $chosen = $variant->product_variant_item->whereIn('id', $variantItemIds);
            if ($chosen->count() !== 1) {
                throw new CartException(
                    'variant_required',
                    "Please choose one {$variant->name} for this product.",
                    422,
                    ['variant_options' => $this->variantOptions($product)],
                );
            }
            $ids[] = $chosen->first()->id;
        }

        return $ids;
    }

    private function activeVariants(Product $product)
    {
        return $product->productVariants()
            ->where('status', 1)
            ->with(['product_variant_item' => fn ($query) => $query->where('status', 1)])
            ->get();
    }

    private function checkStock(Product $product, int $quantity): void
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

    private function couponKey(User $user): string
    {
        return "cart_coupon_{$user->id}";
    }
}
