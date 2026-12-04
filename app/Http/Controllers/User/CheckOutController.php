<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\CartService;
use App\Services\CouponService;
use App\Models\UserAddresses;
use Illuminate\Support\Facades\Auth;

class CheckOutController extends Controller
{
    public function __construct(
        private readonly CartService $cart,
        private readonly CouponService $coupons,
    ) {
    }

    public function index()
    {
        $title = "Checkout";
        $user = Auth::user();
        $items = $this->cart->selectedItems($user);
        $subtotal = $this->cart->subtotal($items);
        $coupon = $this->coupons->current($user);
        $address = UserAddresses::where([
            ["user_id", Auth::user()->id],
            ["is_default", true],
        ])->first();
        $addresses = UserAddresses::where('user_id', Auth::user()->id)->get();
        return view("frontend.pages.check-out", [
            'items' => $items,
            'vendors' => $this->cart->vendors($items),
            'totalQuantity' => $items->sum('quantity'),
            'subtotal' => $subtotal,
            'couponLabel' => $coupon ? $this->coupons->label($coupon) : null,
            'total' => $this->coupons->total($user, $subtotal),
            'title' => $title,
            'address' => $address,
            'addresses' =>  $addresses,
        ]);
    }


    // Set user address for this order
    public function setUserDeliveryAddress(Request $request)
    {
        $request->validate([
            'address_id' => 'required|exists:user_addresses,id',
        ]);
        $address = UserAddresses::findOrFail($request->address_id);
        // Store the address ID in the session for later use
        session()->put('user_delivery_address', $address->id);
        return response([
            "address" => $address,
            "status" => "success",
        ]);
    }
}
