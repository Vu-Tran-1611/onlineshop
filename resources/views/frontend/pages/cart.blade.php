@extends('frontend.layout.mastercart')
@push('styles')
    <style>
        /* Line up the header and every item row: product, original, discount, quantity, subtotal, action */
        .cart-grid {
            grid-template-columns: minmax(0, 1fr) 9rem 9rem 11rem 8rem 8rem;
        }
    </style>
@endpush
@section('content')
    {{-- Order --}}
    <div class ="py-8 relative min-h-screen">
        {{-- Loading --}}
        <div role="status" class="loading absolute w-full h-full hidden items-center justify-center bg-[#eeeeee7d]">
            <svg aria-hidden="true" class="w-8 h-8 text-gray-200 animate-spin dark:text-gray-600 fill-blue-600"
                viewBox="0 0 100 101" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path
                    d="M100 50.5908C100 78.2051 77.6142 100.591 50 100.591C22.3858 100.591 0 78.2051 0 50.5908C0 22.9766 22.3858 0.59082 50 0.59082C77.6142 0.59082 100 22.9766 100 50.5908ZM9.08144 50.5908C9.08144 73.1895 27.4013 91.5094 50 91.5094C72.5987 91.5094 90.9186 73.1895 90.9186 50.5908C90.9186 27.9921 72.5987 9.67226 50 9.67226C27.4013 9.67226 9.08144 27.9921 9.08144 50.5908Z"
                    fill="currentColor" />
                <path
                    d="M93.9676 39.0409C96.393 38.4038 97.8624 35.9116 97.0079 33.5539C95.2932 28.8227 92.871 24.3692 89.8167 20.348C85.8452 15.1192 80.8826 10.7238 75.2124 7.41289C69.5422 4.10194 63.2754 1.94025 56.7698 1.05124C51.7666 0.367541 46.6976 0.446843 41.7345 1.27873C39.2613 1.69328 37.813 4.19778 38.4501 6.62326C39.0873 9.04874 41.5694 10.4717 44.0505 10.1071C47.8511 9.54855 51.7191 9.52689 55.5402 10.0491C60.8642 10.7766 65.9928 12.5457 70.6331 15.2552C75.2735 17.9648 79.3347 21.5619 82.5849 25.841C84.9175 28.9121 86.7997 32.2913 88.1811 35.8758C89.083 38.2158 91.5421 39.6781 93.9676 39.0409Z"
                    fill="currentFill" />
            </svg>
            <div class=" text-black">&emsp;Loading...</div>
        </div>
        {{-- Loading --}}

        @if ($totalQuantity > 0)
            <a href="/"
                class="inline-flex items-center gap-2 mb-6 text-sky-600 hover:text-sky-800 transition text-md font-medium">
                <i class="fa-solid fa-arrow-left"></i>
                Back to Home Page
            </a>
            <div class="bg-white py-3 px-5 rounded-lg shadow-md mb-5">

                {{-- Same columns as the item rows --}}
                <ul class="cart-grid grid items-center gap-4 font-semibold text-slate-800">
                    <li>
                        <input type="checkbox" data-select="all" data-total = "{{ $totalQuantity }}" /> &emsp;Product
                    </li>
                    <li class="text-center">Original Price</li>
                    <li class="text-center">Discount Price</li>
                    <li class="text-center">Quantity</li>
                    <li class="text-center">Sub Total</li>
                    <li class="text-center">Action</li>
                </ul>

            </div>
            @foreach ($vendors as $vendor)
                <div class="bg-white py-3 my-3 px-5 rounded-xl shadow-md">
                    {{-- Vendor Name --}}
                    <h1 class="border-b border-slate-200 py-4">
                        <input type="checkbox" data-select="shop" data-id="{{ $vendor['id'] }}" /> &emsp;<i
                            class="fa-solid fa-shop"></i>&emsp;{{ $vendor['name'] }}
                    </h1>
                    <div class="vendor-items">
                        @foreach ($items as $cartItem)
                            @php
                                $product = $cartItem->product;
                            @endphp
                            @if ($product->shop_profile_id == $vendor['id'])
                                @php
                                    // Regular price with the chosen options; the unit price may be lower (sale or price match)
                                    $originalPrice = (float) $product->price + (float) $cartItem->variantItems()->sum('price');
                                    $unitPrice = $cartItem->unitPrice();
                                    $isMatched = $cartItem->matchedPrice() !== null;
                                    $isDiscounted = $unitPrice < $originalPrice;
                                @endphp
                                {{-- Delete stays a direct child of the row: the remove script hides its parent --}}
                                <div class="cart-grid my-5 grid items-center gap-4 pb-3 border-b border-slate-200">
                                    <div class="flex min-w-0 items-center gap-4">
                                        <input type="checkbox" data-select="item"
                                            data-quantity="{{ $cartItem->quantity }}"
                                            data-vendorid ="{{ $vendor['id'] }}"
                                            class="vendor-{{ $vendor['id'] }} vendor-item"
                                            data-id="{{ $cartItem->id }}" />
                                        <a href="{{ route('product', ['product' => $product->slug]) }}" class="flex-none">
                                            <img width="140" src="{{ asset($cartItem->imagePath()) }}" alt="{{ $product->name }}" />
                                        </a>
                                        <div class="min-w-0">
                                            <a href="{{ route('product', ['product' => $product->slug]) }}"
                                                class="font-bold text-slate-800 hover:text-sky-700 hover:underline">{{ $product->name }}</a>
                                            @foreach ($cartItem->variants() as $variantName => $itemName)
                                                <p class="text-sm capitalize text-slate-600">
                                                    <b>{{ str_replace('_', ' ', $variantName) }}</b>: {{ $itemName }}
                                                </p>
                                            @endforeach
                                        </div>
                                    </div>

                                    {{-- Original price; it is the unit price when nothing is discounted --}}
                                    <span class="text-center {{ $isDiscounted ? 'text-slate-400 line-through' : '' }}">$@if ($isDiscounted){{ $originalPrice }}@else<span
                                            class="price-quotation-{{ $cartItem->id }}">{{ $unitPrice }}</span>@endif</span>

                                    {{-- Discount price: a sale or an approved price match --}}
                                    <div class="flex flex-col items-center gap-1">
                                        @if ($isDiscounted)
                                            <span class="font-semibold text-emerald-700">$<span
                                                    class="price-quotation-{{ $cartItem->id }}">{{ $unitPrice }}</span></span>
                                            <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold {{ $isMatched ? 'bg-emerald-100 text-emerald-800' : 'bg-orange-100 text-orange-800' }}">
                                                {{ $isMatched ? 'Price matched' : 'On sale' }}
                                            </span>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </div>

                                    <div class="flex justify-center">
                                        <p data-id="{{ $cartItem->id }}"
                                            class="decrease decrease-{{ $cartItem->id }} cursor-pointer border-2 border-slate-200 py-1 px-3">
                                            -</p>
                                        <input data-id="{{ $cartItem->id }}" data-max="{{ $product->qty }}"
                                            value="{{ $cartItem->quantity }}" type="text"
                                            class="quantity quantity-{{ $cartItem->id }} text-center w-[60px] border-x-0 border-y-2 border-slate-200 focus:ring-0 focus:border-slate-200"
                                            oninput="this.value = this.value.replace(/[^0-9]/g, '')" />

                                        <p data-id="{{ $cartItem->id }}" data-max="{{ $product->qty }}"
                                            class="increase increase-{{ $cartItem->id }} cursor-pointer border-2 border-slate-200 py-1 px-3">
                                            +</p>
                                    </div>
                                    <span class="text-center font-semibold text-sky-600">$<span
                                            class="price-sum price-sum-{{ $cartItem->id }}">{{ $cartItem->lineTotal() }}</span></span>
                                    <button class="remove remove-{{ $cartItem->id }} mx-auto rounded-lg bg-rose-800 px-4 py-1.5 text-sm font-semibold text-white transition-colors hover:bg-rose-900"
                                        data-url="{{ route('user.cart.delete', $cartItem->id) }}">
                                        <i class="fa-solid fa-trash-can"></i> Delete
                                    </button>
                                </div>
                            @endif
                        @endforeach

                    </div>
                </div>
            @endforeach



            {{-- Checkout Section --}}
            <div class="w-full mt-6">
                <div
                    class="bg-white border border-slate-200 rounded-2xl  flex flex-col md:flex-row justify-between items-center px-8 py-6 gap-6">
                    <div class="flex items-center gap-3">
                        <input type="checkbox" data-select="all" class="accent-sky-700 scale-125" />
                        <label class="text-slate-700 font-semibold">Select All</label>
                    </div>
                    <div class="relative w-full md:w-[320px]">
                        <input type="text"
                            class="coupon w-full bg-white border border-slate-200 rounded-lg px-4 py-3 text-slate-800 placeholder:text-slate-400 focus:ring-2 focus:ring-sky-500 focus:outline-none transition"
                            placeholder="Enter Shop Voucher" />
                        <button
                            class="apply absolute right-2 top-2 bottom-2 px-5 bg-sky-700 hover:bg-sky-800 text-white rounded-lg font-semibold shadow hover:scale-105 transition">Apply</button>
                    </div>
                    <div class="flex flex-col items-end gap-1">
                        <code class="message text-sky-700 text-sm"></code>
                        <p class="text-slate-700 font-semibold text-lg">Total (<span class="total-quantity">0</span> item): <span
                                class="total-price text-2xl text-sky-600 font-bold">$0</span></p>
                    </div>
                    <button href="{{ route('user.check-out') }}"
                        class="check-out bg-sky-700 hover:bg-sky-800 text-white px-10 py-3 rounded-xl shadow-lg font-bold text-lg transition hover:scale-105">
                        <i class="fa-solid fa-credit-card mr-2"></i>Check out
                    </button>
                </div>
            </div>

            <div class="mt-20">
                 {{-- BERT4Rec Recommended Products --}}
                {{-- Cart recommendations load after the page renders; without cart history the hint shows right away --}}
                @if ($loadBert4Rec)
                    @include('frontend.partials.recommendation-placeholder', [
                        'url' => route('recommendations.cart'),
                        'title' => 'Recommended based on your cart items',
                    ])
                @else
                    @include('frontend.sections.bert4rec-recommended-for-you', ['bert4RecRecommendedProducts' => collect()])
                @endif
            </div>

        @else
            <div class="bg-white flex justify-center flex-col items-center h-[30vh] text-2xl">
                <p>
                    <i class="fa-solid fa-circle-xmark"></i> &ensp;Your Cart Is Empty &ensp;<i
                        class="fa-regular fa-face-sad-tear"></i>
                </p>
                <a class="bg-sky-700 hover:bg-sky-800 hover:-translate-y-1 text-white py-3 px-4 my-5 text-xl rounded-lg "
                    href="/">Go
                    Shopping</a>
            </div>
        @endif
    </div>



@endsection
@push('scripts')
    <script>
        $(document).ready(function() {
            function init() {
                $(".coupon").val("");
                $($("input[type= 'checkbox']")).each(function(i, v) {
                    $(v).prop('checked', false);
                });
            }

            //Check user has registered address
            function checkHasAddress() {
                $.ajax({
                    type: "GET",
                    url: "{{ route('user.address.has-address') }}",
                    dataType: "JSON",
                    success: function(response) {
                        if (response.status == 'success') {
                            if (response.hasAddress == false) {
                                Swal.fire({
                                    icon: "warning",
                                    title: "No Shipping Address",
                                    text: "Please add a shipping address before checking out.",
                                    showCancelButton: true,
                                    confirmButtonText: "Add Address",
                                    cancelButtonText: "Cancel"
                                }).then((result) => {
                                    if (result.isConfirmed) {
                                        window.location.replace("{{ route('user.address.index') }}");
                                    }
                                });
                            } else {
                                window.location.replace("{{ route('user.check-out') }}");
                            }
                        }
                    },
                    error: function(jqXHR, textStatus, errorThrown) {
                        console.table(jqXHR);
                    }
                });
            }

            // Go To Check out Page
            $(".check-out").on("click", function(e) {
                e.preventDefault();
                const item = parseInt($('.total-quantity').html());
                if (item > 0) {
                    checkHasAddress();
                } else {
                    Swal.fire({
                        icon: "error",
                        title: "Please Select Item",
                    });
                }
            });
            // Apply Coupon
            $(".apply").on("click", function() {
                const code = $(".coupon").val();
                if (code == "") {
                    Swal.fire({
                        icon: "error",
                        title: "Please Enter Valid Coupon",
                    });
                    return;
                }
                $.ajax({
                    type: "PUT",
                    url: "{{ route('user.apply-coupon') }}",
                    data: {
                        code: code,
                    },
                    dataType: "JSON",
                    success: function(response) {
                        if (response.status == 'success') {
                            $(".total-price").html(
                                `<span class='line-through'>${response.subtotal}</span> <span class='text-xl text-sky-500'>${response.total}</span>`
                            );

                            Swal.fire({
                                icon: "success",
                                title: response.title,
                            });
                            $(".apply").attr("disabled", true);
                            $(".apply").removeClass("hover:bg-sky-800", true);
                            $(".coupon").attr("disabled", true);
                            $(".message").html("Your coupon was applied !");

                        } else {
                            Swal.fire({
                                icon: "error",
                                title: response.title,
                                text: response.text,
                            });
                        }
                    },
                    error: function(jqXHR, textStatus, errorThrown) {
                        console.table(jqXHR)
                    }
                });
            });
            init()
            // Apply coupon

            // Remove Item
            function removeItem(url, hidden) {
                Swal.fire({
                    title: "You Want To Remove This Item",
                    icon: "warning",
                    showCancelButton: true,
                    confirmButtonColor: "#3085d6",
                    cancelButtonColor: "#d33",
                    confirmButtonText: "Yes"
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            type: "DELETE",
                            url: url,
                            dataType: "JSON",
                            success: function(response) {
                                if (response.status == 'success') {
                                    Swal.fire({
                                        title: "Removed",
                                        icon: "success"
                                    });
                                    const checkboxAll = $(
                                        "input[type ='checkbox'][data-select ='all']");
                                    $(checkboxAll).data("total", response.total);
                                    // Show the empty-cart page once the last item is gone
                                    if (response.total == 0) {
                                        window.location.reload();
                                        return;
                                    }
                                    hidden();
                                    checkOnItem();
                                }
                            },
                            error: function(jqXHR, textStatus, errorThrown) {
                                console.table(jqXHR)
                            }
                        });
                    }

                });
            }
            // Get Cart Item
            function getCart(type = null, check = null, itemIDArray = null) {
                $.ajax({
                    type: "GET",
                    url: "{{ route('user.cart.get') }}",
                    data: {
                        type: type,
                        isCheck: check,
                        ids: JSON.stringify(itemIDArray),
                    },
                    dataType: "JSON",
                    beforeSend: function() {
                        $(".loading").removeClass("hidden");
                        $(".loading").addClass("flex");
                    },
                    success: function(response) {
                        $(".total-quantity").html(response.quantity);
                        $(".total-price").html(response.total);
                        $(".loading").removeClass("flex");
                        $(".loading").addClass("hidden");
                    },
                    error: function(jqXHR, textStatus, errorThrown) {
                        console.table(jqXHR);
                        $(".loading").removeClass("flex");
                        $(".loading").addClass("hidden");
                    }
                });
            }
            // Update Cart by sending ajax
            function updateCart(id, quantity) {
                $.ajax({
                    type: "PUT",
                    url: "{{ route('user.cart.update') }}",
                    data: {
                        id: id,
                        quantity: quantity,
                    },

                    dataType: "JSON",
                    beforeSend: function() {
                        $(".loading").removeClass("hidden");
                        $(".loading").addClass("flex");
                    },
                    success: function(response) {
                        if (response.status == 'success') checkOnItem();
                        $(".loading").removeClass("flex");
                        $(".loading").addClass("hidden");
                    },
                    error: function(jqXHR, textStatus, errorThrown) {
                        console.table(jqXHR);
                        $(".loading").removeClass("flex");
                        $(".loading").addClass("hidden");
                    }
                });
            }
            // Quantity item handle  ---------------------------
            function changeQuantity(id, type = null, max = null) {
                let qty = parseInt($(".quantity-" + id).val());

                // Type filter
                if (type == 'inc') {
                    if (qty + 1 > max) return null;
                    qty = qty + 1;
                } else if (type == 'dec') {
                    if (qty <= 1) return null;
                    qty = qty - 1;
                } else {
                    if (qty <= 0) qty = 1;
                    else if (qty > max) qty = max;
                }

                $(".quantity-" + id).val(qty);
                // Keep cents, e.g. a matched price of $128.44
                const priceQuotation = parseFloat($(".price-quotation-" + id).html());
                $(".price-sum-" + id).html(Math.round(qty * priceQuotation * 100) / 100);
                return qty;
            }
            // Quantity item handle  ---------------------------

            // Find Checked Item -------------------
            function checkOnItem() {
                let itemIDArray = [];
                let count = 0;
                $($("input[type= 'checkbox'].vendor-item:visible")).each(function(i, v) {
                    if ($(v).prop("checked") == true) {
                        count += $(v).data("quantity");
                        itemIDArray.push($(v).data('id'));
                    }
                });
                const checkboxAll = $("input[type ='checkbox'][data-select ='all']");
                console.log(count + " " + $(checkboxAll).data("total"));
                if (count == $(checkboxAll).data("total")) $(checkboxAll).prop("checked", true);
                else $(checkboxAll).prop("checked", false);
                getCart(null, null, itemIDArray);
            }
            // Find Checked Item -------------------

            $(".increase").on("click", function() {
                const id = $(this).data("id")
                let max = $(this).data("max");
                const quantity = changeQuantity(id, 'inc', max);
                if (quantity == null) {
                    Swal.fire({
                        icon: "error",
                        text: "This product is limited by quantity",
                    });
                } else updateCart(id, quantity)
            })
            $(".decrease").on("click", function() {
                const id = $(this).data("id")
                const quantity = changeQuantity(id, 'dec');
                if (quantity == null) {
                    const removeBtn = $(".remove-" + id);
                    const url = $(removeBtn).data("url");
                    console.log(url);
                    hidden = () => {
                        $(removeBtn).parent().hide();

                    }
                    removeItem(url, hidden);
                } else updateCart(id, quantity)
            })
            $(".quantity").on("change", function() {
                const id = $(this).data("id")
                const max = $(this).data("max");
                const quantity = changeQuantity(id, null, max);
                updateCart(id, quantity)
            })

            // Remove item

            $(".remove").on("click", function() {
                const url = $(this).data("url");
                hidden = () => {
                    $(this).parent().hide();
                    const items = $($(this).parents().eq(1).find(
                        "input[data-select = 'item']:visible"));
                    console.log(items.length);
                    if (items.length == 0) $(this).parents().eq(2).hide();

                }
                removeItem(url, hidden);


            })

            $("input[type= 'checkbox']").on("click", function() {
                const type = $(this).data('select');
                const check = $(this).prop("checked");


                if (type == 'all') {
                    $($("input[type= 'checkbox']")).each(function(i, v) {
                        $(v).prop('checked', check);
                    });
                    getCart(type, check);

                } else if (type == 'shop') {
                    const vendorID = $(this).data("id");
                    $($(`input[type= 'checkbox'].vendor-${vendorID}`)).each(function(i, v) {
                        $(v).prop('checked', check);
                    });
                    checkOnItem();

                } else {
                    const vendorID = $(this).data('vendorid');
                    const vendorsParent = $(this).parents(".vendor-items");
                    let flag = true;
                    $($(vendorsParent).find("input[data-select ='item']")).each(function(i, v) {
                        if ($(v).prop("checked") == false) flag = false;
                    });
                    if (flag == true)
                        $(`input[data-select="shop"][data-id="${vendorID}"]`).prop("checked", true);
                    else
                        $(`input[data-select="shop"][data-id="${vendorID}"]`).prop("checked", false);
                    checkOnItem()
                }

            });


        });
    </script>
@endpush
