<?php

namespace App\Services\Chat;

use App\Models\CartItem;
use App\Models\PriceMatch;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use App\Services\PriceMatchService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Save the AI's answers to the presentation demo questions and replay them without calling the AI.
// The first live answer to a demo question is saved. An answer that touched the cart is replayed only
// when the cart looks exactly like it did then, and the replay makes the same cart change.
class DemoAnswerCache
{
    private const PREFIX = 'chat_demo:';

    public function __construct(
        private readonly CartService $cart,
        private readonly PriceMatchService $priceMatches,
    ) {
    }

    // Check whether a message is one of the demo questions
    public function isDemoQuestion(string $message): bool
    {
        return in_array(trim($message), array_map('trim', config('chat_demo.questions', [])), true);
    }

    // Describe the cart as "product_id|variant ids" => quantity, or null for a guest
    public function cartSnapshot(?User $user): ?array
    {
        if (!$user) {
            return null;
        }

        return CartItem::where('user_id', $user->id)->get()
            ->mapWithKeys(fn (CartItem $item) => [$this->itemKey($item) => $item->quantity])
            ->sortKeys()
            ->all();
    }

    // Save a live AI answer to a demo question. Skip a log-in request, a waiting remove (it names cart rows)
    // and a price match (each one is a new store decision); a waiting add names only the product, so its
    // Confirm button can be shown again.
    public function record(string $message, ?User $user, ?array $cartBefore, array $data): void
    {
        $pendingType = $data['pending_action']['type'] ?? null;
        if (!$this->isDemoQuestion($message) || !empty($data['login_required']) || !empty($data['price_match_id'])
            || ($pendingType && $pendingType !== 'add')) {
            return;
        }

        $cartItemIds = array_map('intval', (array) ($data['cart_item_ids'] ?? []));
        // Any answer from the cart agent depends on the cart, even one that found it empty
        $touchesCart = !empty($data['cart_checked']) || !empty($data['cart_changed']) || $cartItemIds || $pendingType;
        $shownKeys = CartItem::whereIn('id', $cartItemIds)->get()
            ->sortBy(fn (CartItem $item) => array_search($item->id, $cartItemIds))
            ->map(fn (CartItem $item) => $this->itemKey($item))
            ->values()->all();

        Cache::forever($this->answerKey($message), [
            'data' => array_diff_key($data, array_flip(['cart_item_ids', 'cart_changed'])),
            'cart_before' => $touchesCart ? $cartBefore : null,
            'cart_after' => $touchesCart ? $this->cartSnapshot($user) : null,
            'cart_shown' => $shownKeys,
            'touches_cart' => (bool) $touchesCart,
        ]);
    }

    // Return a saved answer in the AI response format, after making its cart change; null runs the AI instead
    public function replay(string $message, ?User $user): ?array
    {
        $evidence = config('chat_demo.price_matches.' . $this->codeFor($message));
        if ($evidence) {
            return $this->replayPriceMatch($evidence, $user);
        }

        $saved = $this->isDemoQuestion($message) ? Cache::get($this->answerKey($message)) : null;
        if (!$saved) {
            return null;
        }
        if (!$saved['touches_cart']) {
            return $saved['data'];
        }
        // A different cart (or shopper) would make the saved answer wrong
        if ($this->cartSnapshot($user) !== $saved['cart_before']) {
            return null;
        }

        $changed = DB::transaction(fn () => $this->applyCart($user, $saved['cart_before'], $saved['cart_after']));
        $rows = CartItem::where('user_id', $user->id)->get()->keyBy(fn (CartItem $item) => $this->itemKey($item));

        return $saved['data'] + [
            'cart_item_ids' => collect($saved['cart_shown'])->map(fn ($key) => $rows[$key]->id ?? null)->filter()->values()->all(),
            'cart_changed' => $changed,
        ];
    }

    // Return the saved search result IDs for a demo search, running the search once
    public function searchIds(string $keyword, callable $search): array
    {
        $isDemo = in_array(mb_strtolower(trim($keyword)), array_map('mb_strtolower', config('chat_demo.searches', [])), true);

        return $isDemo
            ? Cache::rememberForever(self::PREFIX . 'search:' . sha1(mb_strtolower(trim($keyword))), $search)
            : $search();
    }

    // Forget all saved answers and searches, so the next live run saves new ones
    public function forget(): int
    {
        $keys = collect(config('chat_demo.questions', []))->map(fn ($question) => $this->answerKey($question))
            ->merge(collect(config('chat_demo.searches', []))
                ->map(fn ($keyword) => self::PREFIX . 'search:' . sha1(mb_strtolower(trim($keyword)))));

        return $keys->filter(fn ($key) => Cache::forget($key))->count();
    }

    // Send a pinned competitor listing to the store's rules, like the Price Match Agent would; null for a guest,
    // so the AI asks them to log in. The shopper's earlier matches for the product are cleared so the demo starts fresh.
    private function replayPriceMatch(array $evidence, ?User $user): ?array
    {
        $product = $user ? Product::find($evidence['product_id']) : null;
        if (!$product) {
            return null;
        }

        PriceMatch::where('user_id', $user->id)->where('product_id', $product->id)->delete();
        $decision = $this->priceMatches->decide($user, $product, $evidence);

        return ['response' => $decision['message'], 'price_match_id' => $decision['price_match_id']];
    }

    // Return the demo code of a question, e.g. "j1", or null
    private function codeFor(string $message): ?string
    {
        $code = array_search(trim($message), array_map('trim', config('chat_demo.questions', [])), true);

        return $code === false ? null : $code;
    }

    // Change the cart from one snapshot to another; return whether anything changed
    private function applyCart(User $user, array $before, array $after): bool
    {
        $changed = false;
        foreach (array_keys($before + $after) as $key) {
            $diff = ($after[$key] ?? 0) - ($before[$key] ?? 0);
            if ($diff === 0) {
                continue;
            }
            [$productId, $variantIds] = $this->parseKey($key);
            if ($diff > 0) {
                $this->cart->add($user, Product::findOrFail($productId), $diff, $variantIds);
            } else {
                $item = CartItem::where('user_id', $user->id)->get()->first(fn (CartItem $row) => $this->itemKey($row) === $key);
                $this->cart->remove($user, $item->id, -$diff);
            }
            $changed = true;
        }

        return $changed;
    }

    private function answerKey(string $message): string
    {
        return self::PREFIX . 'answer:' . sha1(trim($message));
    }

    private function itemKey(CartItem $item): string
    {
        return $item->product_id . '|' . implode(',', $item->variant_item_ids);
    }

    private function parseKey(string $key): array
    {
        [$productId, $variants] = explode('|', $key, 2);

        return [(int) $productId, $variants === '' ? [] : array_map('intval', explode(',', $variants))];
    }
}
