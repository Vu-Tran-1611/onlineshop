{{-- Items of the navbar mini cart with quantity, line total and subtotal; also redrawn after chatbot and product page changes --}}
@php
    // Format a price with thousands separators
    $money = fn ($value) => '$' . number_format((float) $value, fmod((float) $value, 1) ? 2 : 0);
@endphp

@foreach ($items as $item)
    <li class="cart-item">
        <a href="{{ route('user.cart') }}" class="flex items-center gap-3 rounded-lg p-2 hover:bg-slate-100">
            <img src="{{ asset($item->imagePath()) }}" alt="{{ $item->product->name }}"
                class="h-14 w-14 flex-none rounded-md bg-slate-50 object-contain" />
            <span class="min-w-0 flex-1">
                <span class="line-clamp-2 text-sm font-medium leading-snug text-slate-800">{{ $item->product->name }}</span>
                @if ($item->variants())
                    <span class="block truncate text-xs capitalize text-slate-500">
                        {{ collect($item->variants())->map(fn ($value, $name) => "{$name}: {$value}")->implode(' · ') }}
                    </span>
                @endif
                <span class="block text-xs text-slate-500">{{ $item->quantity }} × {{ $money($item->unitPrice()) }}</span>
            </span>
            <span class="flex-none font-semibold text-sky-700">{{ $money($item->lineTotal()) }}</span>
        </a>
    </li>
@endforeach

@if ($items->isNotEmpty())
    <li class="mt-2 flex items-center justify-between border-t border-slate-200 px-2 pt-3 text-sm">
        <span class="text-slate-600">{{ $items->sum('quantity') }} {{ $items->sum('quantity') === 1 ? 'item' : 'items' }}</span>
        <span class="text-slate-700">Subtotal
            <span class="text-base font-bold text-slate-900">{{ $money($items->sum(fn ($item) => $item->lineTotal())) }}</span>
        </span>
    </li>
@endif
