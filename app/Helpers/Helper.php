<?php
// Set active for admin navbar

use App\Models\Chat;
use App\Models\ShopProfile;
use App\Models\User;
use App\Models\UserAddresses;
use App\Models\Category;

function setActive(array $routes)
{
    foreach ($routes as $route) {
        if (request()->routeIs($route))
            return "active";
    }
};

// Check table is Empty
function isTableEmpty($model)
{
    return $model->isEmpty();
}

// Check sale

function checkSale($product)
{
    $currentDate = Date("Y-m-d");
    if (
        $product->offer_price > 0 && $currentDate >= $product->offer_start_price
        && $currentDate <=  $product->offer_end_price
    ) return true;
    else return false;
}

// Calculate Sale

function calculateSalePercent($product)
{
    $discountPrice = $product->price - $product->offer_price;
    $percent =  ($discountPrice / $product->price) * 100;
    return number_format($percent, 0);
}

// Get Product type
function getProductType($product)
{
    if (!isset($product) || !$product->product_type) {
        return null;
    }

    $type = "";
    switch ($product->product_type) {
        case 'top':
            $type = "TOP";
            break;
        case 'best':
            $type = "BEST";
            break;
        case 'featured':
            $type = "FEATURED";
            break;
        case 'new_arrival':
            $type = "NEW";
            break;
        default:
            $type = null;
            break;
    }
    return $type;
}


function getAllType()
{
    return ["" => "All", "featured" => "Featured", "best" => "Best", "top" => "Top", "new_arrival" => "New Arrival"];
}

// Chat -------------------------------------
function getReceivers(): array
{
    $user = auth()->user();
    $userId = $user->id;

    // Get all unique user IDs that have chatted with the current user
    $receiverIds = Chat::where('sender_id', $userId)->pluck('receiver_id')->toArray();
    $senderIds = Chat::where('receiver_id', $userId)->pluck('sender_id')->toArray();
    $chatUserIds = array_unique(array_merge($receiverIds, $senderIds));
    $chatUserIds = array_diff($chatUserIds, [$userId]); // Remove self if present

    if ($user->role === 'user') {
        // Get shop profiles for each user ID
        return ShopProfile::whereIn('user_id', $chatUserIds)->get()->all();
    } else {
        // Get users for each user ID
        return User::whereIn('id', $chatUserIds)->get()->all();
    }
}


function getUserOrderAddress()
{
    $addresses = UserAddresses::where('user_id', auth()->id());
    // Use the address picked at checkout, if it is still the user's
    $addr = session()->get('user_delivery_address');
    if ($addr && (clone $addresses)->whereKey($addr)->exists()) return $addr;
    // Otherwise the default address, or any saved one; null when the user has none
    return (clone $addresses)->orderByDesc('is_default')->value('id');
}

// Chat -------------------------------------

// Product link ------------------------------

/**
 * Public link to a product page, always on APP_URL
 * (e.g. https://demo.fashion-shop.uk in production, http://127.0.0.1:8001 locally),
 * regardless of which host the request came in on.
 */
function productUrl(string $slug): string
{
    return rtrim(config('app.url'), '/') . route('product', ['product' => $slug], false);
}

// Turn a product description into plain text, without the leading bold title
function descriptionText(?string $html): string
{
    $html = (string) $html;
    if (preg_match_all('/<p[^>]*>(.*?)<\/p>/is', $html, $matches) && !empty($matches[1])) {
        $html = implode(' ', $matches[1]);
    }

    return \Illuminate\Support\Str::squish(strip_tags(str_replace('<', ' <', $html)));
}
