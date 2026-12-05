@php
    // Stock line for this card; restocks are loaded once per request
    $stockLabel = app(\App\Services\Ai\ProductRestockService::class)->label($p);
    $outOfStock = $stockLabel['tone'] === 'out';
@endphp
<li
    class="w-full h-full cursor-pointer group bg-white rounded-xl overflow-hidden shadow-lg relative hover:shadow-2xl hover:-translate-y-2 transition-all hover:border-sky-600 flex flex-col justify-between leading-6 border border-slate-100">
       <div class="relative">
           <img class="h-64 w-full object-cover group-hover:scale-105 transition-transform duration-300 {{ $outOfStock ? 'opacity-60 grayscale' : '' }}"
               src="{{ isset($p->thumb_image) ? asset($p->thumb_image) : '' }}"/>
           <div class="absolute top-2 left-2 flex gap-2 w-full pr-2 justify-between">
               <span class="bg-sky-600 rounded-full text-white px-3 py-1 text-xs shadow">
                   {{ getProductType($p) }}
               </span>
               @if ($outOfStock)
                   <span class="bg-slate-800/85 rounded-full text-white px-3 py-1 text-xs font-semibold shadow flex items-center gap-1">
                       <i class="fa-solid fa-lock" aria-hidden="true"></i> Out of stock
                   </span>
               @endif

           </div>
           {{-- <div class="absolute top-2 right-2">
               @if (isset($isWishlist))
                   <button data-id="{{ $p->id }}"
                       class="bg-white hover:bg-pink-200 rounded-full p-1 shadow transition remove-from-wishlist">
                       <i class="fa-regular fa-heart text-pink-600"></i>
                   </button>
               @else
                   <button class="bg-white hover:bg-sky-100 rounded-full p-2 shadow transition add-to-wishlist"
                       data-id="{{ isset($p) ? $p->id : '' }}">
                       <i class="fa-regular fa-heart text-sky-600"></i>
                   </button>
               @endif
           </div> --}}
       </div>
       <div class="p-4 flex flex-1 flex-col gap-2">
           <h1 class="min-h-[3rem] text-base text-slate-800 group-hover:text-sky-700" title="{{ $p->name }}">
               {{  \Illuminate\Support\Str::limit($p->name, 35, '...') }}
           </h1>

           <div class="flex items-center justify-between mt-2">
                <div>
                    @if (checkSale($p))
                    <span class="font-bold text-lg text-gray-400 line-through">${{ $p->price }}</span>
                    <span class="text-orange-700 font-bold text-lg ">${{ $p->offer_price }}</span>
                    @else
                        <span class="text-orange-700 font-bold text-lg">${{ $p->price }}</span>
                    @endif
                </div>

               <span class="text-xs text-slate-500 flex items-center gap-1">
                   <i class="fa-solid fa-fire text-orange-700"></i> {{ $p->soldCount() }} Sold
               </span>
           </div>
           {{-- Stock status under the price --}}
           <div>
               @include('frontend.partials.stock-label', ['label' => $stockLabel, 'size' => 'sm'])
           </div>
           <div class="flex gap-1 mt-1">
               @php
                   $avgRating = $p->averageRating();
                   $numberOfReviews = $p->numberOfReviews();
               @endphp
               @for ($i = 0; $i < 5; $i++)
                   <i
                       class="fa-star {{ $i < $avgRating ? 'fa-solid text-yellow-400' : 'fa-regular text-slate-300' }}"></i>
               @endfor
               <span class="text-xs text-slate-400 ml-1">({{ $numberOfReviews }})</span>
           </div>
           <button data-url="{{ route('product', ['product' => $p->slug]) }}"
               class="product mt-3 w-full bg-sky-700 hover:bg-sky-800 text-white rounded-lg py-1.5 font-medium transition-all opacity-0 group-hover:opacity-100 group-hover:translate-y-0 translate-y-2 duration-200">
               View Details
           </button>
       </div>
   </li>
