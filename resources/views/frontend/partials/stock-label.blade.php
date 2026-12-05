{{-- Stock line, e.g. "Only 4 left · more arriving Dec 18, 2026"; $label comes from ProductRestockService::stockLabels() --}}
@php
    // Colors: in stock, low stock, out of stock
    $tones = [
        'in' => 'bg-emerald-50 text-emerald-800 ring-emerald-200',
        'low' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'out' => 'bg-rose-50 text-rose-800 ring-rose-200',
    ];
@endphp
<p class="inline-flex items-center gap-1.5 rounded-full font-semibold ring-1 {{ ($size ?? '') === 'sm' ? 'px-2 py-0.5 text-xs' : 'px-3 py-1 text-sm' }} {{ $tones[$label['tone']] }} {{ $class ?? '' }}"
    data-stock-tone="{{ $label['tone'] }}">
    <i class="fa-solid fa-box" aria-hidden="true"></i>
    {{ $label['text'] }}
</p>
