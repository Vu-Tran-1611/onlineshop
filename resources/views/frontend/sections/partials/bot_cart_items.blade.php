{{-- Cart item cards for the shopping assistant: variants, quantity and line total --}}
@php
    // Format a price with thousands separators
    $money = fn ($value) => '$' . number_format((float) $value, fmod((float) $value, 1) ? 2 : 0);
@endphp

<div class="flex flex-col gap-3" aria-label="Cart items">
    <ul class="flex flex-col gap-3">
        @foreach ($items as $item)
            @php($url = route('product', ['product' => $item->product->slug]))
            {{-- Center the text block beside the photo --}}
            <li class="flex items-center gap-4 rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                <a href="{{ $url }}" target="_blank" rel="noopener noreferrer"
                    class="flex h-32 w-32 flex-none items-center justify-center overflow-hidden rounded-lg bg-slate-50 sm:h-40 sm:w-40">
                    <img src="{{ asset($item->imagePath()) }}" alt="{{ $item->product->name }}" loading="lazy"
                        class="h-full w-full object-contain">
                </a>
                <div class="flex min-w-0 flex-1 flex-col">
                    <a href="{{ $url }}" target="_blank" rel="noopener noreferrer"
                        class="line-clamp-2 font-semibold leading-snug text-slate-800 hover:text-sky-700">
                        {{ $item->product->name }}
                    </a>
                    @if ($item->variants())
                        <p class="mt-0.5 text-sm capitalize text-slate-500">
                            {{ collect($item->variants())->map(fn ($value, $name) => "{$name}: {$value}")->implode(' · ') }}
                        </p>
                    @endif
                    @php($shortText = descriptionText($item->product->short_description))
                    @if ($shortText !== '')
                        <p class="mt-1 line-clamp-2 text-sm text-slate-600">{{ $shortText }}</p>
                    @endif
                    <p class="mt-2 text-sm text-slate-600">
                        {{ $item->quantity }} × {{ $money($item->unitPrice()) }}
                        = <span class="text-base font-bold text-orange-700">{{ $money($item->lineTotal()) }}</span>
                    </p>
                    @if ($item->matchedPrice() !== null)
                        <span class="mt-1 w-fit rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Price matched</span>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>

    @if (!$summary)
        {{-- Only some rows are shown (e.g. after an add): still offer the cart --}}
        <div class="flex justify-end">
            <a href="{{ route('user.cart') }}"
                class="rounded-lg bg-sky-700 px-3 py-1.5 text-sm font-medium text-white transition-colors hover:bg-sky-800">Go to cart</a>
        </div>
    @endif

    @if ($summary)
        <div class="flex items-center justify-between rounded-xl bg-slate-100 px-4 py-3 text-sm">
            <span class="text-slate-700">
                {{ $summary['quantity'] }} {{ $summary['quantity'] === 1 ? 'item' : 'items' }} ·
                Subtotal <span class="font-bold text-slate-900">{{ $money($summary['subtotal']) }}</span>
            </span>
            <a href="{{ route('user.cart') }}"
                class="rounded-lg bg-sky-700 px-3 py-1.5 font-medium text-white transition-colors hover:bg-sky-800">Go to cart</a>
        </div>
    @endif
</div>
