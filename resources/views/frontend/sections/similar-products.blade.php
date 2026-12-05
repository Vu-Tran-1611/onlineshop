{{-- Similar products for the product page (ML service: similar_products) --}}
<div>
    <div class="flex items-center gap-3 my-8">
        <span class="block w-10 h-1 bg-gradient-to-r from-sky-400 to-sky-700 rounded"></span>
        <h1 class="text-slate-700 uppercase text-2xl font-bold tracking-wide">
            You May Also Like These Products
        </h1>
        <span class="block flex-1 h-1 bg-gradient-to-l from-sky-400 to-sky-700 rounded"></span>
    </div>
    <div class="grid gap-4 pt-5 grid-cols-5">
        @include('frontend.partials.filtered-product-list', ['products' => $similarProducts])
    </div>
</div>
