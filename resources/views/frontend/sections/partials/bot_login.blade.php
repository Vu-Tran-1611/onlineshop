{{-- Log in card for cart requests from guests --}}
<div class="w-full rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-label="Log in to use your cart">
    <div class="flex items-center gap-3">
        <span class="flex h-10 w-10 flex-none items-center justify-center rounded-full bg-sky-100 text-sky-700">
            <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
        </span>
        <p class="text-lg font-semibold text-slate-800">Sign in to shop with me</p>
    </div>

    <ul class="mt-3 space-y-1.5 text-slate-600">
        <li><i class="fa-solid fa-check mr-2 text-emerald-600" aria-hidden="true"></i>Add and change items just by chatting</li>
        <li><i class="fa-solid fa-check mr-2 text-emerald-600" aria-hidden="true"></i>Your cart is saved on every device</li>
        <li><i class="fa-solid fa-check mr-2 text-emerald-600" aria-hidden="true"></i>Check out faster</li>
    </ul>

    <div class="mt-4 flex flex-wrap gap-2">
        <a href="{{ route('login') }}"
            class="inline-flex min-w-[7.5rem] items-center justify-center rounded-lg border border-transparent bg-sky-700 px-4 py-1.5 font-medium text-white transition-colors hover:bg-sky-800">
            Log in
        </a>
        <a href="{{ route('register') }}"
            class="inline-flex min-w-[7.5rem] items-center justify-center rounded-lg border border-sky-700 bg-white px-4 py-1.5 font-medium text-sky-800 transition-colors hover:bg-sky-50">
            Create account
        </a>
    </div>
</div>
