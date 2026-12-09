<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\PriceMatch;
use App\Models\Product;
use App\Models\SubCategory;
use App\Models\User;
use App\Services\Ai\ProductRestockService;
use App\Services\Ai\ProductSearchService;
use App\Services\Chat\ChatCartService;
use App\Services\Chat\ChatMemoryService;
use App\Services\Chat\DemoAnswerCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class BotChatController extends Controller
{
    // Match MAX_PRODUCTS in the ML product search agent
    private const MAX_PRODUCTS = 12;

    public function __construct(
        private readonly ChatMemoryService $memory,
        private readonly ProductSearchService $productSearch,
        private readonly ChatCartService $chatCart,
        private readonly ProductRestockService $restocks,
        private readonly DemoAnswerCache $demoAnswers,
    ) {
    }

    // Answer a message using the conversation history
    public function chat(Request $request)
    {
        $validated = $request->validate([
            'message' => 'required|string|max:2000',
        ]);

        $baseUrl = config('services.fastapi_ai.url') ?: config('services.python_api.url');
        if (empty($baseUrl)) {
            return response()->json([
                'message' => 'FastAPI URL is not configured.',
            ], 500);
        }

        [$conversationId, $conversation] = $this->resolveConversation($request);
        $endpoint = rtrim($baseUrl, '/') . '/chat';
        $user = Auth::user();
        // A fresh cart-only token for this message, so the cart agent can act for a logged-in shopper
        $cartToken = $this->chatCart->createToken($user);

        try {
            // Replay a saved answer to a demo question, or ask the AI
            $data = $this->demoAnswers->replay($validated['message'], $user);
            if ($data !== null) {
                usleep(config('chat_demo.cached_reply_delay_ms', 0) * 1000);
            } else {
                $cartBefore = $this->demoAnswers->isDemoQuestion($validated['message']) ? $this->demoAnswers->cartSnapshot($user) : null;
                $response = Http::timeout(100)
                    ->acceptJson()
                    // Query parameter kept for ML service versions without history support
                    ->withQueryParameters(['questions' => $validated['message']])
                    ->post($endpoint, array_filter([
                        'message' => $validated['message'],
                        'history' => $this->memory->historyForAi($conversation),
                        'cart_token' => $cartToken?->plainTextToken,
                    ]));

                if (!$response->successful()) {
                    return response()->json([
                        'message' => 'Bot service returned an error.',
                        'details' => $response->json() ?? $response->body(),
                    ], $response->status());
                }
                $data = (array) $response->json();
                $this->demoAnswers->record($validated['message'], $user, $cartBefore, $data);
            }

            $answer = $this->memory->stripNotes((string) ($data['response'] ?? ''));
            $products = $this->loadProducts($data['products'] ?? []);
            // Products the inventory agent answered about show a stock line
            $stockIds = array_map('intval', (array) ($data['stock_product_ids'] ?? []));
            $badgeCategories = $this->loadBadgeCategories('name', $data['narrow_categories'] ?? []);
            $cart = [
                'items' => $this->chatCart->items($user, $data['cart_item_ids'] ?? []),
                'pending' => $this->chatCart->pendingFromAi($user, $data['pending_action'] ?? null),
                'login' => (bool) ($data['login_required'] ?? false),
            ];
            // A price match the store decided; an approved one offers Add to cart
            $priceMatch = $this->loadPriceMatch($user, $data['price_match_id'] ?? null);
            $cart['pending'] ??= $this->priceMatchAdd($user, $priceMatch);
            // Send a guest back to this page after they log in
            if ($cart['login'] && !$user) {
                $request->session()->put('url.intended', url()->previous());
            }

            $this->memory->append($conversationId, Auth::id(), $conversation, [
                $this->message('user', $validated['message']),
                $this->message('assistant', $answer, $products, $badgeCategories, $cart, $stockIds, $priceMatch),
            ]);
            $this->queueConversationCookie($conversationId);

            return response()->json(array_merge([
                'answer' => $answer,
                'answer_html' => $this->renderAnswer($answer),
                'products_html' => $this->renderPriceMatch($user, $priceMatch, $cart['pending'])
                    . $this->renderProducts($products, $this->addToConfirm($cart['pending'], isLast: true), $stockIds),
                'badges_html' => $this->renderBadges($badgeCategories),
            ], $this->cartReply($cart, isLast: true), $this->cartChange($user, (bool) ($data['cart_changed'] ?? false))));
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Bot service is temporarily unavailable.',
                'error' => $e->getMessage(),
            ], 502);
        } finally {
            // The token is only for this message
            $this->chatCart->deleteToken($cartToken);
        }
    }

    // Return the current conversation for the chat box to redraw
    public function history(Request $request): JsonResponse
    {
        $id = $request->cookie(ChatMemoryService::COOKIE);
        $conversation = $this->memory->isValidId($id) ? $this->memory->load($id, Auth::id()) : null;

        $stored = $conversation['messages'] ?? [];
        $lastIndex = array_key_last($stored);
        $messages = array_map(function (array $message, int $index) use ($lastIndex) {
            $products = $this->loadProducts($message['product_ids'] ?? []);
            $badgeCategories = $this->loadBadgeCategories('id', $message['badge_category_ids'] ?? []);
            $cart = [
                'items' => $this->chatCart->items(Auth::user(), $message['cart_item_ids'] ?? []),
                'pending' => $message['pending_action'] ?? null,
                'login' => $message['login_required'] ?? false,
            ];

            return array_merge([
                'role' => $message['role'],
                'content' => $message['content'],
                'answer_html' => $message['role'] === 'assistant' ? $this->renderAnswer($message['content']) : null,
                'products_html' => $this->renderPriceMatch(Auth::user(), $this->loadPriceMatch(Auth::user(), $message['price_match_id'] ?? null),
                    $index === $lastIndex ? $cart['pending'] : null)
                    . $this->renderProducts($products, $this->addToConfirm($cart['pending'], $index === $lastIndex),
                    $message['stock_product_ids'] ?? []),
                'badges_html' => $this->renderBadges($badgeCategories),
            ], $this->cartReply($cart, isLast: $index === $lastIndex));
        }, $stored, array_keys($stored));

        return response()->json(['messages' => $messages]);
    }

    // Show a clicked subcategory badge without asking the AI, and save it to the conversation
    public function browse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => 'required|integer',
            'sub_category_id' => 'required|integer',
        ]);

        $category = Category::where('status', 1)->find($validated['category_id']);
        $subCategory = SubCategory::where('status', 1)
            ->where('category_id', $category?->id)
            ->find($validated['sub_category_id']);

        if (!$category || !$subCategory) {
            return response()->json(['message' => 'Category not found.'], 404);
        }

        $found = $this->productSearch->search(category: $category->name, subcategory: $subCategory->name);
        $products = $this->loadProducts($found['products']->pluck('id')->all());

        // Same text as the button the user clicked, so the history reads the same
        $question = "Show me {$subCategory->name}";
        $label = "{$subCategory->name} from {$category->name}";
        $answer = $products->isEmpty()
            ? "Sorry, there are no {$label} right now."
            : "Here are some {$label}.";

        [$conversationId, $conversation] = $this->resolveConversation($request);
        $this->memory->append($conversationId, Auth::id(), $conversation, [
            $this->message('user', $question),
            $this->message('assistant', $answer, $products),
        ]);
        $this->queueConversationCookie($conversationId);

        return response()->json([
            'answer' => $answer,
            'answer_html' => $this->renderAnswer($answer),
            'products_html' => $this->renderProducts($products),
            'badges_html' => '',
        ]);
    }

    // Carry out or cancel the pending cart change of the last answer, without asking the AI
    public function confirm(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action_id' => 'required|string|max:64',
            'decision' => 'required|in:confirm,cancel',
            // Variant options picked on the product card
            'variant_item_ids' => 'nullable|array|max:10',
            'variant_item_ids.*' => 'integer',
        ]);

        $user = Auth::user();
        [$conversationId, $conversation] = $this->resolveConversation($request);
        $last = $conversation ? end($conversation['messages']) : null;
        $pending = $last['pending_action'] ?? null;

        // Only the last answer's action can be confirmed, and only by a shopper
        if (!$user || $user->role !== 'user' || !$pending || $pending['id'] !== $validated['action_id']) {
            return response()->json(['message' => 'This request has expired. Please ask again.'], 409);
        }

        if ($validated['decision'] === 'confirm') {
            $question = 'Yes, go ahead';
            $result = $this->chatCart->confirm($user, $pending, array_map('intval', $validated['variant_item_ids'] ?? []));
        } else {
            $question = 'No, cancel';
            $result = ['answer' => "Okay, I didn't change your cart.", 'items' => collect()];
        }
        $cart = ['items' => $result['items'], 'pending' => null, 'login' => false];

        $this->memory->append($conversationId, $user->id, $conversation, [
            $this->message('user', $question),
            $this->message('assistant', $result['answer'], null, null, $cart),
        ]);
        $this->queueConversationCookie($conversationId);

        return response()->json(array_merge([
            'question' => $question,
            'answer' => $result['answer'],
            'answer_html' => $this->renderAnswer($result['answer']),
            'products_html' => '',
            'badges_html' => '',
        ], $this->cartReply($cart, isLast: true), $this->cartChange($user, $validated['decision'] === 'confirm')));
    }

    // Delete the conversation and forget its cookie
    public function reset(Request $request): JsonResponse
    {
        $id = $request->cookie(ChatMemoryService::COOKIE);
        if ($this->memory->isValidId($id) && $this->memory->load($id, Auth::id()) !== null) {
            $this->memory->clear($id);
        }
        Cookie::queue(Cookie::forget(ChatMemoryService::COOKIE));

        return response()->json(['reset' => true]);
    }

    // Find this browser's conversation, or start a new one
    private function resolveConversation(Request $request): array
    {
        $id = $request->cookie(ChatMemoryService::COOKIE);
        if ($this->memory->isValidId($id)) {
            $conversation = $this->memory->load($id, Auth::id());
            if ($conversation !== null) {
                return [$id, $conversation];
            }
        }

        // Expired, missing or another account's conversation: start a new one, never reuse the ID
        return [$this->memory->newId(), null];
    }

    // Refresh the conversation cookie for another 7 days
    private function queueConversationCookie(string $id): void
    {
        Cookie::queue(
            ChatMemoryService::COOKIE,
            $id,
            ChatMemoryService::TTL_MINUTES,
            '/',
            null,
            request()->secure(),
            true,
            false,
            'lax'
        );
    }

    // Build a stored message; assistant messages keep the products, badges and cart rows they showed
    private function message(
        string $role,
        string $content,
        ?Collection $products = null,
        ?Collection $badgeCategories = null,
        array $cart = [],
        array $stockProductIds = [],
        ?PriceMatch $priceMatch = null
    ): array {
        $products ??= collect();
        $badgeCategories ??= collect();
        $cartItems = $cart['items'] ?? collect();

        return [
            'role' => $role,
            'content' => $content,
            'product_ids' => $products->pluck('id')->all(),
            'stock_product_ids' => $stockProductIds,
            'price_match_id' => $priceMatch?->id,
            // Short list so follow-ups like "the second one" can be understood
            'products_note' => $products->values()->map(fn (Product $product, int $i) => sprintf(
                '%d. %s $%s (id %d)',
                $i + 1,
                $product->name,
                checkSale($product) ? $product->offer_price : $product->price,
                $product->id
            ))->implode('; ') ?: null,
            'badge_category_ids' => $badgeCategories->pluck('id')->all(),
            // Offered subcategories, so a typed "jeans" can be understood
            'badges_note' => $badgeCategories->map(fn (Category $category) => sprintf(
                '%s: %s',
                $category->name,
                $category->subCategories->pluck('name')->implode(', ')
            ))->implode('; ') ?: null,
            'cart_item_ids' => $cartItems->pluck('id')->all(),
            // Shown cart rows, so "remove the second one" can be understood
            'cart_note' => $cartItems->isEmpty() ? null : $this->chatCart->note($cartItems),
            // A cart change waiting for the shopper's Confirm or Cancel
            'pending_action' => $cart['pending'] ?? null,
            'login_required' => $cart['login'] ?? false,
            'at' => now()->toIso8601String(),
        ];
    }

    // Return the new cart count and mini cart items when the cart changed, so the navbar updates
    private function cartChange(?User $user, bool $changed): array
    {
        if (!$user || !$changed) {
            return ['cart_quantity' => null, 'mini_cart_html' => null];
        }

        return [
            'cart_quantity' => $this->chatCart->totalQuantity($user),
            'mini_cart_html' => $this->chatCart->renderMiniCart($user),
        ];
    }

    // Render cart cards, Confirm/Cancel buttons (only on the last answer) and a log in button
    private function cartReply(array $cart, bool $isLast): array
    {
        $pending = $cart['pending'] ?? null;

        return [
            'cart_html' => $this->chatCart->renderItems(Auth::user(), $cart['items'] ?? collect()),
            // An add shows its buttons on the product card instead
            'confirm_html' => $pending && $isLast && $pending['type'] !== 'add'
                ? view('frontend.sections.partials.bot_confirm', ['actionId' => $pending['id']])->render()
                : '',
            'login_html' => !empty($cart['login']) && !Auth::check()
                ? view('frontend.sections.partials.bot_login')->render()
                : '',
        ];
    }

    // Render the answer as Markdown with raw HTML escaped
    private function renderAnswer(string $answer): string
    {
        return Str::markdown($answer, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);
    }

    // Return the product, action and variant choices that get Confirm/Cancel on the product card (adds only)
    private function addToConfirm(?array $pending, bool $isLast): ?array
    {
        return $isLast ? $this->chatCart->confirmCard($pending) : null;
    }

    // Render product cards, or nothing when there are no products; $stockIds get a stock line
    private function renderProducts(Collection $products, ?array $confirm = null, array $stockIds = []): string
    {
        if ($products->isEmpty()) {
            return '';
        }
        $stock = $this->restocks->stockLabels($products->whereIn('id', $stockIds));

        return view('frontend.sections.partials.bot_product_cards', compact('products', 'confirm', 'stock'))->render();
    }

    // Load a price match of this shopper, or null
    private function loadPriceMatch(?User $user, mixed $id): ?PriceMatch
    {
        return $user && is_numeric($id)
            ? PriceMatch::with('product')->where('user_id', $user->id)->find((int) $id)
            : null;
    }

    // Offer an add of 1 for an approved match, unless the item is already in the cart or needs options picked
    private function priceMatchAdd(?User $user, ?PriceMatch $match): ?array
    {
        $product = $match?->product;
        if (!$user || !$match || !app(\App\Services\PriceMatchService::class)->usable($match) || !$product
            || CartItem::where('user_id', $user->id)->where('product_id', $product->id)->exists()
            || $product->productVariants()->where('status', 1)->exists()) {
            return null;
        }

        return ['id' => (string) Str::uuid(), 'type' => 'add', 'product_id' => $product->id, 'quantity' => 1,
            'variants' => [], 'summary' => "Add 1 {$product->name} at the matched price"];
    }

    // Render our item and the competitor's side by side with the store's decision, or nothing
    private function renderPriceMatch(?User $user, ?PriceMatch $match, ?array $pending): string
    {
        if (!$match || !$match->product) {
            return '';
        }
        $addActionId = ($pending['type'] ?? null) === 'add' && ($pending['product_id'] ?? null) === $match->product_id
            ? $pending['id'] : null;
        $inCart = $user && CartItem::where('user_id', $user->id)->where('product_id', $match->product_id)->exists();

        return view('frontend.sections.partials.bot_price_match_cards', compact('match', 'addActionId', 'inCart'))->render();
    }

    // Render subcategory badges, or nothing when there are none
    private function renderBadges(Collection $categories): string
    {
        return $categories->isEmpty()
            ? ''
            : view('frontend.sections.partials.bot_badges', compact('categories'))->render();
    }

    // Load active categories by name or ID, with their subcategories that have products
    private function loadBadgeCategories(string $column, mixed $values): Collection
    {
        $values = collect(is_array($values) ? $values : [])->filter(fn ($value) => is_scalar($value))->unique()->values();
        if ($values->isEmpty()) {
            return collect();
        }

        $hasProducts = fn ($query) => $query->where('status', 1)->where('is_approved', 1);

        return Category::where('status', 1)
            ->whereIn($column, $values)
            ->with(['subCategories' => fn ($query) => $query
                ->where('status', 1)
                ->whereHas('products', $hasProducts)
                ->orderBy('id')])
            ->get()
            ->filter(fn (Category $category) => $category->subCategories->isNotEmpty())
            ->sortBy(fn (Category $category) => $values->search($category->{$column}))
            ->values();
    }

    // Load active products in the order the agent chose
    private function loadProducts(mixed $ids): Collection
    {
        $ids = collect(is_array($ids) ? $ids : [])
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->take(self::MAX_PRODUCTS)
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return Product::with(['brand:id,name', 'category:id,name'])
            ->whereIn('id', $ids)
            ->where('status', 1)
            ->where('is_approved', 1)
            ->get()
            ->sortBy(fn (Product $product) => $ids->search($product->id))
            ->values();
    }
}
