<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PriceMatch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;

// Decide price-match requests with the store rules in config/price_match.php, and give approved prices to the cart
class PriceMatchService
{
    // Active approved prices per user: [user id => [product id => price]]
    private array $active = [];

    // Check the evidence the AI found and save the decision; return what the shopper is told
    public function decide(User $user, Product $product, array $competitor): array
    {
        $storePrice = $this->currentPrice($product);
        $retailer = $this->retailerName($competitor['retailer_url']) ?? ($competitor['retailer'] ?? 'That store');
        $price = round((float) $competitor['price'], 2);
        $rules = config('price_match');

        if (!$product->status || !$product->is_approved) {
            return $this->reply('refused', 'product_unavailable', 'This product is not available, so it cannot be price matched.');
        }

        // An unused approved match is still good: show it again instead of making a new one
        $current = $this->activeMatch($user->id, $product->id);
        if ($current) {
            return $this->reply('approved', 'already_matched', sprintf(
                'You already have a matched price of **%s** for this item. Add it to your cart and place your order by **%s** to get it.',
                $this->money($current->approved_price), $this->deadline($current)
            ), $current);
        }

        $today = PriceMatch::where('user_id', $user->id)->where('created_at', '>=', now()->startOfDay())->count();
        if ($today >= $rules['daily_requests']) {
            return $this->reply('refused', 'too_many_requests', sprintf(
                "You've reached today's limit of %d price-match requests. Please try again tomorrow.", $rules['daily_requests']
            ));
        }

        $gap = $storePrice > 0 ? round(($storePrice - $price) / $storePrice * 100, 1) : 0;
        $notNew = $this->notNewWord(($competitor['condition'] ?? '') . ' ' . $competitor['title']);
        [$reason, $message] = match (true) {
            $product->qty <= 0 => ['out_of_stock', "This item is out of stock, so we can't price match it right now."],
            $this->retailerName($competitor['retailer_url']) === null
                => ['retailer_not_accepted', "We only match prices from major US retailers, and this listing isn't from one of them."],
            $notNew !== null => ['not_new', "The {$retailer} listing is {$notNew}, not new, so we can't match it."],
            $price >= $storePrice => ['not_lower', sprintf(
                'Our price (**%s**) is already the same as or lower than %s (**%s**), so there is nothing to match.',
                $this->money($storePrice), $retailer, $this->money($price)
            )],
            $gap > $rules['max_gap_percent'] => ['gap_too_large', sprintf(
                "%s's price (**%s**) is **%s%%** lower than ours (**%s**). We match gaps up to **%d%%**, because bigger gaps usually mean a different or used item.",
                $retailer, $this->money($price), $gap, $this->money($storePrice), $rules['max_gap_percent']
            )],
            PriceMatch::where('user_id', $user->id)->where('product_id', $product->id)
                ->where('status', PriceMatch::APPROVED)->where('created_at', '>=', now()->subDays($rules['cooldown_days']))->exists()
                => ['recently_matched', sprintf("This item already had a price match in the last %d days, so we can't match it again yet.", $rules['cooldown_days'])],
            default => [null, null],
        };

        $match = PriceMatch::create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'store_price' => $storePrice,
            'competitor_price' => $price,
            'approved_price' => $reason ? null : $price,
            'retailer' => $retailer,
            'retailer_url' => $competitor['retailer_url'],
            'competitor_title' => $competitor['title'],
            'competitor_description' => $competitor['description'] ?? null,
            'competitor_condition' => $competitor['condition'] ?? null,
            'competitor_image_url' => $competitor['image_url'] ?? null,
            'status' => $reason ? PriceMatch::REFUSED : PriceMatch::APPROVED,
            'reason' => $reason ?? 'matched',
            'expires_at' => $reason ? null : now()->addHours($rules['valid_hours']),
        ]);
        unset($this->active[$user->id]);

        return $reason
            ? $this->reply('refused', $reason, $message, $match)
            : $this->reply('approved', 'matched', sprintf(
                '%s sells the same new item for **%s**, which is within our %d%% price-match limit, so we matched it. '
                . 'To get this price, add the item to your cart and place your order by **%s** (within %d hours). '
                . 'After that, the price goes back to **%s**.',
                $retailer, $this->money($price), $rules['max_gap_percent'], $this->deadline($match), $rules['valid_hours'],
                $this->money($storePrice)
            ), $match);
    }

    // Return the shopper's matched price for a product, or null
    public function matchedPrice(int $userId, int $productId): ?float
    {
        $this->active[$userId] ??= PriceMatch::active()->with('product')->where('user_id', $userId)->orderBy('id')->get()
            ->filter(fn (PriceMatch $match) => $this->stillLower($match))
            ->mapWithKeys(fn (PriceMatch $match) => [$match->product_id => (float) $match->approved_price])->all();

        return $this->active[$userId][$productId] ?? null;
    }

    // Return the shopper's unused, unexpired price match for a product that is still below our price, or null
    public function activeMatch(?int $userId, int $productId): ?PriceMatch
    {
        $match = $userId ? PriceMatch::active()->with('product')->where('user_id', $userId)->where('product_id', $productId)->latest()->first() : null;

        return $match && $this->stillLower($match) ? $match : null;
    }

    // Return the price customers pay today (the sale price during a sale)
    public function currentPrice(Product $product): float
    {
        return (float) (checkSale($product) ? $product->offer_price : $product->price);
    }

    // Check an approved match can still be used: unused, not expired, and below our price today
    public function usable(PriceMatch $match): bool
    {
        return $match->isActive() && $this->stillLower($match);
    }

    // Check an approved price is still below our price; a later price drop makes the match pointless
    private function stillLower(PriceMatch $match): bool
    {
        return $match->product && (float) $match->approved_price < $this->currentPrice($match->product);
    }

    // Mark the matches used by an order, so each approved price covers one order
    public function markUsed(User $user, Collection $items, Order $order): void
    {
        PriceMatch::active()->where('user_id', $user->id)
            ->whereIn('product_id', $items->pluck('product_id'))
            ->update(['order_id' => $order->id]);
        unset($this->active[$user->id]);
    }

    // Return "Dec 9, 3:00 PM ET" for when an approved price ends
    public function deadline(PriceMatch $match): string
    {
        return $match->expires_at->timezone(config('price_match.timezone'))->format('M j, g:i A T');
    }

    // Return the retailer's name for an accepted website, or null
    public function retailerName(string $url): ?string
    {
        $host = preg_replace('/^www\./', '', mb_strtolower((string) parse_url($url, PHP_URL_HOST)));
        foreach (config('price_match.retailers') as $domain => $name) {
            if ($host === $domain || str_ends_with($host, ".{$domain}")) {
                return $name;
            }
        }

        return null;
    }

    private function notNewWord(string $text): ?string
    {
        foreach (config('price_match.not_new_words') as $word) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/i', $text)) {
                return $word;
            }
        }

        return null;
    }

    private function reply(string $status, string $reason, string $message, ?PriceMatch $match = null): array
    {
        return [
            'status' => $status,
            'reason' => $reason,
            'message' => $message,
            'price_match_id' => $match?->id,
            'approved_price' => $match?->approved_price,
            'expires_at' => $match?->expires_at?->toIso8601String(),
        ];
    }

    private function money(float $amount): string
    {
        return '$' . number_format($amount, 2);
    }
}
