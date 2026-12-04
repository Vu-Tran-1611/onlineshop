<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Exceptions\CartException;
use App\Services\CartService;
use App\Services\CouponService;
use App\Models\UserProductInteraction;
use App\Services\RecommendationApiService;
use App\Models\Product;

class CartController extends Controller
{
    public function __construct(
        private readonly CartService $cart,
        private readonly CouponService $coupons,
    ) {
    }

    public function getInteractions($userID,$interaction_types){
        return UserProductInteraction::where("user_id", $userID)
        ->orderBy("created_at", "desc")
        ->whereIn("interaction_type",$interaction_types)
        ->get()
        ->map(function ($interaction) {
            return [
                "product_id" => $interaction->product_id,
                "category_id" => $interaction->product ? $interaction->product->sub_category_id : null,
                "interaction_type" => $interaction->interaction_type
            ];
        })
        ->toArray();

    }
    // return cart view
    public function index()
    {
        $title = "Cart";
        $user = Auth::user();
        $userID = $user->id;
        $this->cart->resetCheckout($user);
        $items = $this->cart->items($user);
        $vendors = $this->cart->vendors($items);

        $bert4RecRecommendedProducts = collect();
        try{
            $recommendationService = new RecommendationApiService();
            $interactionsForBert4Rec = $this->getInteractions($userID, [UserProductInteraction::CART_ADD]);
            //------------- Bert4rec ----------------
            $bert4recResponse = $recommendationService->getUserRecentRecommendations(Auth::id(),$interactionsForBert4Rec,"bert4rec", 20);
            $bert4recRecommendedProductIDs = $bert4recResponse["recommendations"];
            $bert4RecRecommendedProducts = Product::whereIn("id", $bert4recRecommendedProductIDs)
            ->where("status", 1)
            ->where("is_approved", 1)
            ->get()
            ->sortBy(function ($product) use ($bert4recRecommendedProductIDs) {
                return array_search($product->id, $bert4recRecommendedProductIDs);
            });
            //------------- Bert4rec ----------------
        }
        catch(\Exception $e){
            $bert4RecRecommendedProducts = collect();
        }


        return view("frontend.pages.cart", [
            'items' => $items,
            'vendors' => $vendors,
            'totalQuantity' => $items->sum('quantity'),
            'title' =>  $title,
            'bert4RecRecommendedProducts' => $bert4RecRecommendedProducts,
        ]);
    }

    // Add to cart
    public function addToCart(Request $request)
    {
        if(!Auth::check()) {
            return response([
                "status" => 'error',
                "message" => "You need to login first"
            ], 401);
        }

        $request->validate([
            'product_id' => 'required|integer',
            'quantity' => 'required|integer|min:1',
            'variant_item_ids' => 'nullable|array',
            'variant_item_ids.*' => 'integer',
        ]);

        $user = Auth::user();
        $product = Product::findOrFail($request->product_id);
        $countBefore = $this->cart->items($user)->count();

        try {
            $item = $this->cart->add($user, $product, (int) $request->quantity, $request->input('variant_item_ids', []));
        } catch (CartException $e) {
            return response(["status" => 'error', "message" => $e->getMessage()], $e->status);
        }

        return response([
            "status" => 'success',
            "message" => "Product was added to your cart",
            "cart" => $this->cart->totalQuantity($user),
            "price" => $item->unitPrice(),
            "image_url" => asset($item->imagePath()),
            "name" => $product->name,
            "isShowInMiniCart" => $this->cart->items($user)->count() > $countBefore,
            // Full mini cart, so the navbar shows quantities and the subtotal
            "mini_cart_html" => view('frontend.layout.partials.mini_cart_items', ['items' => $this->cart->items($user)])->render(),
        ]);
    }

    // Update Cart
    public function update(Request $request)
    {
        try {
            $this->cart->setQuantity(Auth::user(), (int) $request->id, intval($request->quantity));
        } catch (CartException $e) {
            return response(['status' => "error", "message" => $e->getMessage()], $e->status);
        }
        return response(['status' => "success"]);
    }

    // Tick the chosen items for checkout and return their total
    public function get(Request $request)
    {
        $user = Auth::user();
        if ($request->type == "all") {
            if ($request->isCheck == 'true') $this->cart->select($user, null);
            else $this->cart->select($user, []);
        } else {
            $this->cart->select($user, json_decode($request->ids) ?? []);
        }

        $selected = $this->cart->selectedItems($user);
        return response([
            'total' => $this->coupons->total($user, $this->cart->subtotal($selected)),
            "quantity" => $selected->sum('quantity'),
        ]);
    }
    // Delete
    public function delete(string $id)
    {
        try {
            $this->cart->remove(Auth::user(), (int) $id);
        } catch (CartException $e) {
            return response(["status" => "error", "message" => $e->getMessage()], $e->status);
        }
        return response(["status" => "success", "total" => $this->cart->totalQuantity(Auth::user())]);
    }

    // Check coupon
    public function applyCoupon(Request $request)
    {
        $user = Auth::user();
        $selected = $this->cart->selectedItems($user);
        // Check any item is selected
        if ($selected->isEmpty()) {
            return response([
                "status" => "unsuccess",
                "title" => "Please Select The Item",
            ]);
        }

        try {
            $this->coupons->apply($user, (string) $request->code);
        } catch (CartException $e) {
            return response([
                "status" => "unsuccess",
                "title" => $e->getMessage(),
                "text" => "Let's Join Our Events To Get Coupon",
            ]);
        }

        $subtotal = $this->cart->subtotal($selected);
        return response([
            "status" => "success",
            "title" => "Applied Coupon",
            "total" => $this->coupons->total($user, $subtotal),
            "subtotal" => $subtotal,
        ]);
    }
}
