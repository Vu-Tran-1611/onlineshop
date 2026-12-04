<?php

namespace App\Services;

use App\Exceptions\CartException;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ShopProfile;
use App\Models\User;
use App\Models\UserProductInteraction;
use Illuminate\Database\Eloquent\Collection;

// Cart rows of a shopper, shared by the website, the AI cart API and the chatbot
class CartService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly VariantService $variants,
        private readonly CouponService $coupons,
    ) {
    }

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

        $variantItemIds = $this->variants->validate($product, $variantItemIds);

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
        $this->stock->check($product, $newQuantity);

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

    // Set an item's quantity (cart page + / - buttons, "make it 2" in the chatbot)
    public function setQuantity(User $user, int $cartItemId, int $quantity): CartItem
    {
        $item = $this->find($user, $cartItemId);
        $this->stock->check($item->product, $quantity);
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
        $this->coupons->forget($user);
    }

    // Delete the paid items and the coupon after an order is placed
    public function clearSelected(User $user): void
    {
        CartItem::where('user_id', $user->id)->where('is_selected', true)->delete();
        $this->coupons->forget($user);
    }
}
