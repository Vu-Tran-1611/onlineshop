{{-- Price match for the shopping assistant: our item and the competitor's item side by side, then the store's decision --}}
@php
    // Format a price with thousands separators
    $money = fn ($value) => '$' . number_format((float) $value, fmod((float) $value, 1) ? 2 : 0);
    $product = $match->product;
    $approved = $match->status === \App\Models\PriceMatch::APPROVED;
    $ourPhoto = asset($product->thumb_image);
    // Split a long store title like "Apple iPad (10th Generation): with A14 chip, ..." into a name and details
    [$theirName, $theirDetails] = array_pad(explode(': ', $match->competitor_title, 2), 2, null);
    $theirDescription = $match->competitor_description ?: $theirDetails;
    $ourText = descriptionText($product->short_description);
    $priceMatches = app(\App\Services\PriceMatchService::class);
    // Usable: unused, not expired and still below our price today
    $usable = $approved && $priceMatches->usable($match);
    $priceDropped = $approved && $match->isActive() && !$usable;
@endphp

<section class="flex flex-col gap-3" aria-label="Price match">
    <div class="grid grid-cols-2 gap-3">
        {{-- Our item --}}
        <article class="flex flex-col overflow-hidden rounded-xl border-2 border-sky-900 bg-white shadow-sm">
            <span class="bg-sky-900 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-white">Our store · {{ config('app.name') }}</span>
            <a href="{{ route('product', ['product' => $product->slug]) }}" target="_blank" rel="noopener noreferrer"
                class="flex h-40 items-center justify-center bg-slate-50 p-2">
                <img src="{{ $ourPhoto }}" alt="{{ $product->name }}" loading="lazy" class="h-full w-full object-contain">
            </a>
            <div class="flex flex-1 flex-col gap-1 p-3">
                <p class="line-clamp-2 font-semibold leading-snug text-slate-800">{{ $product->name }}</p>
                <p class="text-xs text-slate-500">New</p>
                @if ($ourText !== '')
                    <p class="line-clamp-3 text-sm text-slate-600">{{ $ourText }}</p>
                @endif
                <div class="mt-auto flex flex-wrap items-baseline gap-x-2">
                    @if ($usable)
                        <span class="text-2xl font-bold text-emerald-700">{{ $money($match->approved_price) }}</span>
                        <span class="text-sm font-semibold text-gray-400 line-through">{{ $money($priceMatches->currentPrice($product)) }}</span>
                    @else
                        <span class="text-2xl font-bold text-orange-700">{{ $money($priceDropped ? $priceMatches->currentPrice($product) : $match->store_price) }}</span>
                    @endif
                </div>
            </div>
        </article>

        {{-- The competitor's item, without a link to their site --}}
        <article class="flex flex-col overflow-hidden rounded-xl border border-slate-300 bg-white shadow-sm">
            <span class="bg-slate-600 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-white">{{ $match->retailer }}</span>
            <div class="relative flex h-40 items-center justify-center bg-slate-50 p-2">
                <img src="{{ $match->competitor_image_url ?: $ourPhoto }}" alt="{{ $match->competitor_title }}" loading="lazy"
                    referrerpolicy="no-referrer" class="h-full w-full object-contain"
                    onerror="this.onerror=null; this.src='{{ $ourPhoto }}'; this.nextElementSibling.classList.remove('hidden');">
                <span class="{{ $match->competitor_image_url ? 'hidden' : '' }} absolute bottom-1 left-1 rounded bg-white/90 px-1.5 text-[11px] text-slate-500">Photo from our store</span>
            </div>
            <div class="flex flex-1 flex-col gap-1 p-3">
                <p class="line-clamp-2 font-semibold leading-snug text-slate-800">{{ $theirName }}</p>
                <p class="text-xs capitalize text-slate-500">{{ $match->competitor_condition ?: 'Condition not listed' }}</p>
                @if ($theirDescription)
                    <p class="line-clamp-3 text-sm text-slate-600">{{ $theirDescription }}</p>
                @endif
                <span class="mt-auto text-2xl font-bold text-slate-700">{{ $money($match->competitor_price) }}</span>
            </div>
        </article>
    </div>

    {{-- The store's decision --}}
    @if ($approved)
        <div class="flex flex-wrap items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">
            <i class="fa-solid fa-circle-check text-lg text-emerald-700" aria-hidden="true"></i>
            <p class="flex-1">
                Price matched to <b>{{ $money($match->approved_price) }}</b>.
                @if ($usable)
                    Add it to your cart and place your order by <b>{{ $priceMatches->deadline($match) }}</b>
                    to get this price; after that it goes back to <b>{{ $money($priceMatches->currentPrice($product)) }}</b>.
                @elseif ($priceDropped)
                    Our price has since dropped to <b>{{ $money($priceMatches->currentPrice($product)) }}</b>, so you get the lower price anyway.
                @elseif ($match->order_id)
                    Used on an order.
                @else
                    This price has expired.
                @endif
            </p>
            @if ($usable)
                @if ($addActionId)
                    <button type="button" data-bot-confirm="confirm" data-action-id="{{ $addActionId }}"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-700 px-4 py-1.5 font-medium text-white transition-colors hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50">
                        <i class="fa-solid fa-cart-plus" aria-hidden="true"></i> Add to cart
                    </button>
                @elseif ($inCart)
                    <a href="{{ route('user.cart') }}"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-700 px-4 py-1.5 font-medium text-white transition-colors hover:bg-emerald-800">
                        <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i> Go to cart
                    </a>
                @else
                    <a href="{{ route('product', ['product' => $product->slug]) }}" target="_blank" rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-700 px-4 py-1.5 font-medium text-white transition-colors hover:bg-emerald-800">
                        Choose options
                    </a>
                @endif
            @endif
        </div>
    @else
        <div class="flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
            <i class="fa-solid fa-circle-info text-lg text-amber-700" aria-hidden="true"></i>
            <p class="flex-1">No price match this time. Our price stays <b>{{ $money($match->store_price) }}</b>.</p>
        </div>
    @endif
</section>
