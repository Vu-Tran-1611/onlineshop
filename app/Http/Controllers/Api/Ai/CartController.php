<?php

namespace App\Http\Controllers\Api\Ai;

use App\Exceptions\CartException;
use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\User;
use App\Services\Ai\ProductAvailabilityService;
use App\Services\CartService;
use App\Services\VariantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Let AI agents read, add to and remove from the token owner's cart
class CartController extends Controller
{
    public function __construct(
        private readonly CartService $cart,
        private readonly VariantService $variants,
        private readonly ProductAvailabilityService $lookup,
    ) {
    }

    // Return every item in the cart with totals
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $items = $this->cart->items($user);

        return response()->json([
            'success' => true,
            'count' => $items->count(),
            'total_quantity' => (int) $items->sum('quantity'),
            'subtotal' => round($this->cart->subtotal($items), 2),
            'items' => $items->map(fn (CartItem $item) => $this->itemData($item))->values(),
        ]);
    }

    // Add a product found by id or name, with optional variants like {"Size": "M"}
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required_without:name', 'nullable', 'integer'],
            'name' => ['required_without:product_id', 'nullable', 'string', 'min:2', 'max:255'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:100'],
            'variants' => ['nullable', 'array'],
            'variants.*' => ['string'],
        ]);

        $user = $request->user();

        try {
            $product = $this->findProduct($data);
            $variantIds = $this->variants->idsFromNames($product, $data['variants'] ?? []);
            $item = $this->cart->add($user, $product, (int) ($data['quantity'] ?? 1), $variantIds);
        } catch (CartException $e) {
            return $this->error($e);
        }

        return response()->json([
            'success' => true,
            'message' => "Added {$product->name} to the cart.",
            'item' => $this->itemData($item),
            'cart' => $this->cartTotals($user),
        ], 201);
    }

    // Set an item's quantity to an exact number, e.g. "make it 2"
    public function update(Request $request, int $cartItemId): JsonResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $user = $request->user();

        try {
            $item = $this->cart->setQuantity($user, $cartItemId, (int) $data['quantity']);
        } catch (CartException $e) {
            return $this->error($e);
        }

        return response()->json([
            'success' => true,
            'message' => "Set the quantity to {$item->quantity}.",
            'item' => $this->itemData($item->load('product.productImageGalleries')),
            'cart' => $this->cartTotals($user),
        ]);
    }

    // Remove an item, or only lower its quantity when "quantity" is given
    public function destroy(Request $request, int $cartItemId): JsonResponse
    {
        $data = $request->validate([
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);

        $user = $request->user();

        try {
            $item = $this->cart->remove($user, $cartItemId, $data['quantity'] ?? null);
        } catch (CartException $e) {
            return $this->error($e);
        }

        return response()->json([
            'success' => true,
            'removed' => $item === null,
            'message' => $item === null ? 'Removed the item from the cart.' : "Lowered the quantity to {$item->quantity}.",
            'item' => $item ? $this->itemData($item) : null,
            'cart' => $this->cartTotals($user),
        ]);
    }

    // Find the product by id, or by name when exactly one product matches
    private function findProduct(array $data): Product
    {
        if (!empty($data['product_id'])) {
            $product = Product::find($data['product_id']);
            if (!$product) {
                throw new CartException('product_not_found', 'No product has this id.', 404);
            }
            return $product;
        }

        // Same name lookup as the availability API: exact first, then Meilisearch partial matches
        $matches = $this->lookup->findByName($data['name'])['products'];

        if ($matches->isEmpty()) {
            throw new CartException('product_not_found', "No product matches \"{$data['name']}\".", 404);
        }
        if ($matches->count() > 1) {
            throw new CartException(
                'ambiguous_name',
                'Several products match this name. Ask the user which one, then send its product_id.',
                409,
                ['candidates' => $matches->map(fn (Product $product) => [
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'url' => productUrl($product->slug),
                ])->values()->all()],
            );
        }

        // The lookup loads only a few columns, so load the full product for adding
        return Product::findOrFail($matches->first()->id);
    }

    private function itemData(CartItem $item): array
    {
        return [
            'cart_item_id' => $item->id,
            'product_id' => $item->product_id,
            'name' => $item->product->name,
            'variants' => (object) $item->variants(),
            'quantity' => $item->quantity,
            'unit_price' => round($item->unitPrice(), 2),
            'line_total' => round($item->lineTotal(), 2),
            'in_stock_qty' => (int) $item->product->qty,
            'image_url' => asset($item->imagePath()),
            'url' => productUrl($item->product->slug),
        ];
    }

    private function cartTotals(User $user): array
    {
        $items = $this->cart->items($user);

        return [
            'count' => $items->count(),
            'total_quantity' => (int) $items->sum('quantity'),
            'subtotal' => round($this->cart->subtotal($items), 2),
        ];
    }

    private function error(CartException $e): JsonResponse
    {
        return response()->json(array_merge([
            'success' => false,
            'error' => $e->error,
            'message' => $e->getMessage(),
        ], $e->data), $e->status);
    }
}
