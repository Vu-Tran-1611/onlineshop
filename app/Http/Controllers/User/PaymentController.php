<?php

namespace App\Http\Controllers\User;

use App\Exceptions\CartException;
use App\Http\Controllers\Controller;
use App\Jobs\SendOrderNotificationMailJob;
use App\Models\Order;
use App\Models\OrderProduct;
use Carbon\Carbon;
use App\Services\CartService;
use App\Services\CouponService;
use App\Services\PriceMatchService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Cashier;

class PaymentController extends Controller
{
    public function __construct(
        private readonly CartService $cart,
        private readonly CouponService $coupons,
        private readonly PriceMatchService $priceMatches,
        private readonly StockService $stock,
    ) {
    }

    // Cash Payment
    public function store($payment_status, $payment_method)
    {
        $user = Auth::user();
        $items = $this->cart->selectedItems($user);
        // Stop a resent request (e.g. a refreshed Stripe return page) from placing an empty order
        if ($items->isEmpty()) {
            return redirect()->route('user.profile.orders');
        }
        $subtotal = $this->cart->subtotal($items);
        $coupon = $this->coupons->current($user);
        $current = Carbon::now();
        $invoice_id = $user->id;
        $invoice_id .= $current->isoFormat('YYMMDDkkmm');

        try {
            // Take the stock and save the order together, so a failure leaves both unchanged
            $order = DB::transaction(function () use ($user, $items, $subtotal, $coupon, $invoice_id, $payment_status, $payment_method) {
                // A card order is already paid, so it is never refused here
                $this->stock->take($items, allowShortage: $payment_method === 'card');

                return $this->createOrder($user, $items, $subtotal, $coupon, $invoice_id, $payment_status, $payment_method);
            });
        } catch (CartException $e) {
            return redirect()->route('user.check-out')->with('error', $e->getMessage());
        }
        $this->cart->clearSelected($user);


        SendOrderNotificationMailJob::dispatch(
            $order->user,
            $order,
            'pending'
        )->onQueue('emails');


        session()->forget('user_delivery_address');
        // Redirect so Back or refresh opens a GET page instead of resending the payment
        return redirect()->route('user.payment.order-success', $order->id);
    }

    // Save the order and its products
    private function createOrder($user, $items, $subtotal, $coupon, $invoice_id, $payment_status, $payment_method): Order
    {
        $order =  Order::create([
            'invoice_id' =>  $invoice_id,
            'user_id' => $user->id,
            'sub_total' => $subtotal,
            'total' => $this->coupons->total($user, $subtotal),
            "product_qty" => $items->sum('quantity'),
            "payment_method" => $payment_method,
            "payment_status" => $payment_status,
            "user_address_id" => getUserOrderAddress(),
            "coupon" =>  $coupon ? $coupon->name : "",
            "order_status" => "pending",
        ]);
        foreach ($items as $item) {
            $variants = $item->variants();
            OrderProduct::create([
                'order_id' =>  $order->id,
                'product_id' => $item->product_id,
                'vendor_id' => $item->product->shop_profile_id,
                'product_name' => $item->product->name,
                "variants" => json_encode($variants),
                "variant_total" => count($variants),
                "unit_price" => $item->unitPrice(),
                "qty" => $item->quantity,
            ]);
        };
        // Each approved price match covers one order
        $this->priceMatches->markUsed($user, $items, $order);

        return $order;
    }

    // Show the success page of the user's own order
    public function orderSuccess(int $id)
    {
        $order = Order::where('user_id', Auth::id())->findOrFail($id);
        return view("frontend.pages.payment-success", [
            "title" => "Payment Success",
            "order" => $order
        ]);
    }


    //  Stripe Payment
    public function makePayment(Request $request)
    {
        // An order needs a delivery address
        if (!getUserOrderAddress()) {
            return redirect()->route('user.address.index')
                ->withErrors(['address' => 'Please add a delivery address before checking out.']);
        }

        if ($request->payment_method == 'cash') return self::store(0, 'cash');

        // Check stock before sending the shopper to Stripe
        try {
            $this->stock->checkItems($this->cart->selectedItems($request->user()));
        } catch (CartException $e) {
            return redirect()->route('user.check-out')->with('error', $e->getMessage());
        }
        $priceIDs = array();
        $stripe = new \Stripe\StripeClient(config('services.stripe.secret'));
        foreach ($this->cart->selectedItems($request->user()) as $item) {
            $product =  $stripe->products->create([
                'name' => $item->product->name
            ]);
            $price = $stripe->prices->create([
                'product' => $product->id,
                'unit_amount' => (int) round($item->unitPrice() * 100),
                'currency' => 'usd',
            ]);
            $priceIDs[$price->id] =  $item->quantity;
        };
        return $request->user()->checkout($priceIDs, [
            'success_url' => route('user.payment.payment-success') . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('user.payment.payment-cancel'),
        ]);
    }

    public function paymentSuccess(Request $request)
    {
        $sessionId = $request->session_id;

        if ($sessionId === null) {
            return redirect()->route('not-found');
        }

        $session = Cashier::stripe()->checkout->sessions->retrieve($sessionId);

        if ($session->payment_status !== 'paid') {
            return redirect()->route('not-found');
        }

        return $this->store(1, 'card');
    }

    public function paymentCancel()
    {
        return view("frontend.pages.payment-cancel", [
            "title" => "Payment Cancel"
        ]);
    }
}
