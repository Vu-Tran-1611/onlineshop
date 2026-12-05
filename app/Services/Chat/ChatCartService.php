<?php

namespace App\Services\Chat;

use App\Exceptions\CartException;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Services\VariantService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;

// Connect the chatbot to the shopper's cart: per-message tokens, cart cards and confirmed actions
class ChatCartService
{
    private const TOKEN_NAME = 'ai-cart-chat';

    // A token only has to last for one chat request
    private const TOKEN_MINUTES = 5;

    public function __construct(
        private readonly CartService $cart,
        private readonly VariantService $variants,
    ) {
    }

    // Create a cart-only token for one chat message; only active shoppers get one
    public function createToken(?User $user): ?NewAccessToken
    {
        if (!$user || $user->role !== 'user' || $user->status !== 'active') {
            return null;
        }

        return $user->createToken(self::TOKEN_NAME, ['cart'], now()->addMinutes(self::TOKEN_MINUTES));
    }

    // Delete the token as soon as the chat request is answered
    public function deleteToken(?NewAccessToken $token): void
    {
        $token?->accessToken->delete();
    }

    // Load the shopper's cart rows by id, in the given order; ids of other users are ignored
    public function items(?User $user, mixed $ids): Collection
    {
        $ids = collect(is_array($ids) ? $ids : [])->filter(fn ($id) => is_int($id))->unique()->values()->all();
        if (!$user || !$ids) {
            return new Collection();
        }

        return CartItem::with('product.productImageGalleries')
            ->where('user_id', $user->id)
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (CartItem $item) => array_search($item->id, $ids))
            ->values();
    }

    // Check a pending action from the AI and give it an id, or return null when it is not usable
    public function pendingFromAi(?User $user, mixed $pending): ?array
    {
        if (!$user || !is_array($pending) || !is_string($pending['summary'] ?? null)) {
            return null;
        }

        $summary = Str::limit($pending['summary'], 200);
        $type = $pending['type'] ?? null;

        if ($type === 'add') {
            $productId = $pending['product_id'] ?? null;
            $quantity = $pending['quantity'] ?? 1;
            $variants = collect($pending['variants'] ?? [])->filter(fn ($value, $key) => is_string($key) && is_string($value));
            if (!is_int($productId) || !is_int($quantity) || $quantity < 1 || $quantity > 100) {
                return null;
            }

            return ['id' => (string) Str::uuid(), 'type' => 'add', 'product_id' => $productId,
                'quantity' => $quantity, 'variants' => $variants->all(), 'summary' => $summary];
        }

        if ($type === 'remove') {
            $items = collect($pending['items'] ?? [])
                ->filter(fn ($item) => is_int($item['cart_item_id'] ?? null))
                ->map(fn ($item) => [
                    'cart_item_id' => $item['cart_item_id'],
                    'quantity' => is_int($item['quantity'] ?? null) && $item['quantity'] > 0 ? $item['quantity'] : null,
                ])
                ->values();
            // Keep only rows that are in this shopper's cart
            $owned = $this->items($user, $items->pluck('cart_item_id')->all())->pluck('id')->all();
            $items = $items->filter(fn ($item) => in_array($item['cart_item_id'], $owned, true))->values();

            return $items->isEmpty() ? null
                : ['id' => (string) Str::uuid(), 'type' => 'remove', 'items' => $items->all(), 'summary' => $summary];
        }

        return null;
    }

    // Return what the product card needs for a pending add: the product, the action and its variant choices
    public function confirmCard(?array $pending): ?array
    {
        if (!$pending || $pending['type'] !== 'add') {
            return null;
        }
        $product = Product::with('productImageGalleries')->find($pending['product_id']);

        return [
            'product_id' => $pending['product_id'],
            'action_id' => $pending['id'],
            'variants' => $product ? $this->variants->choices($product, $pending['variants'] ?? []) : [],
        ];
    }

    // Carry out a confirmed action; return the answer and the cart rows to show.
    // Variant options picked on the card replace the ones the AI suggested; the cart checks they belong to the product.
    public function confirm(User $user, array $pending, array $pickedVariantIds = []): array
    {
        try {
            if ($pending['type'] === 'add') {
                $product = Product::find($pending['product_id']);
                if (!$product) {
                    throw new CartException('product_not_found', 'This product is no longer available.', 404);
                }
                $variantIds = $pickedVariantIds ?: $this->variants->idsFromNames($product, $pending['variants']);
                $item = $this->cart->add($user, $product, $pending['quantity'], $variantIds);
                $options = collect($item->variants())->map(fn ($value, $name) => ucfirst($name) . ": {$value}")->implode(', ');

                return ['answer' => "Done! I added {$pending['quantity']} {$product->name}" . ($options ? " ({$options})" : '') . ' to your cart.',
                    'items' => $this->items($user, [$item->id])];
            }

            $kept = [];
            foreach ($pending['items'] as $row) {
                $item = $this->cart->remove($user, $row['cart_item_id'], $row['quantity']);
                if ($item) {
                    $kept[] = $item->id;
                }
            }

            return ['answer' => 'Done! I updated your cart.', 'items' => $this->items($user, $kept)];
        } catch (CartException $e) {
            $options = collect($e->data['variant_options'] ?? [])
                ->map(fn ($values, $name) => ucfirst($name) . ': ' . implode(', ', $values))
                ->implode('; ');

            return ['answer' => "Sorry, I couldn't do that. {$e->getMessage()}" . ($options ? " Options: {$options}." : ''),
                'items' => new Collection()];
        }
    }

    // Describe shown cart rows for the AI, so "remove the second one" can be understood
    public function note(BaseCollection $items): ?string
    {
        return $items->values()->map(fn (CartItem $item, int $i) => sprintf(
            '%d. %s%s x%d (cart_item_id %d)',
            $i + 1,
            $item->product->name,
            $item->variants() ? ' (' . collect($item->variants())->map(fn ($v, $k) => "{$k}: {$v}")->implode(', ') . ')' : '',
            $item->quantity,
            $item->id
        ))->implode('; ') ?: null;
    }

    // Render the navbar mini cart items, so the page shows chat changes without a reload
    public function renderMiniCart(User $user): string
    {
        return view('frontend.layout.partials.mini_cart_items', ['items' => $this->cart->items($user)])->render();
    }

    public function totalQuantity(User $user): int
    {
        return $this->cart->totalQuantity($user);
    }

    // Render cart item cards, with the cart total when the whole cart is shown
    public function renderItems(?User $user, BaseCollection $items): string
    {
        if (!$user || $items->isEmpty()) {
            return '';
        }

        $cartItems = $this->cart->items($user);
        $wholeCart = $cartItems->count() === $items->count();

        return view('frontend.sections.partials.bot_cart_items', [
            'items' => $items,
            'summary' => $wholeCart ? [
                'quantity' => $cartItems->sum('quantity'),
                'subtotal' => $this->cart->subtotal($cartItems),
            ] : null,
        ])->render();
    }
}
