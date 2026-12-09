# Full-Stack Laravel E-Commerce Shop with Recommendation and AI Shopping Assistant

This project is a full-stack e-commerce platform built with Laravel and MySQL. It supports product browsing, cart, wishlist, checkout, coupon discounts, vendor product uploads, admin management, and real-time customer-vendor chat. The platform also integrates two FastAPI services: a product recommendation system for personalized suggestions and an AI shopping assistant for product search and store-policy support.

## 1. Live Demo

Live application: [https://demo.fashion-shop.uk](https://demo.fashion-shop.uk)

## 2. Key Features

### Customer Features

- Register, log in, log out, forgot and reset password
- Browse products by category, sub-category, brand, shop, or flash sale
- Search products by keyword with filters for price range and product type
- View product detail pages with image gallery, variants, and customer reviews
- See a stock line under the price on product pages, product cards and chat cards ("Only 4 left · more arriving Dec 18, 2026", "Out of stock · back Jan 20, 2027"); out-of-stock products show a lock badge on their cards, and Add to Cart and the quantity selector are locked on the product page. Restocks are loaded once per request (`ProductRestockService` is scoped), so a page of cards runs one restock query
- Add products to cart with variant selection; update quantities or remove items
- Apply coupon codes (percentage or fixed discount) at cart stage
- Checkout with saved delivery address; pay via Stripe or Cash on Delivery
- Track order status and view order details in profile
- Manage multiple saved delivery addresses with a default address
- Add and remove products from a wishlist
- Submit star ratings (1-5), written reviews, and up to 5 review images per product
- Follow and unfollow vendor shops
- Chat with vendors in real time
- Receive personalized product recommendations based on browsing and purchase behavior
- Ask the AI shopping assistant for product and store-policy support

### Vendor Features

- Manage shop profile: name, banner, contact info, and social media links
- Create and manage products with full details: price, offer price, SKU, descriptions, SEO fields
- Manage product image gallery with multiple uploaded images
- Create and manage product variants (e.g., color, size) and variant items with default selection
- View orders containing the vendor's products and update per-line-item status
- View a dashboard with monthly revenue and order count charts, and order status breakdown
- Chat with customers in real time

### Admin Features

- Manage user accounts: create, edit, delete, activate, or deactivate
- Review and approve or reject vendor-uploaded products
- Manage product status, product type, image gallery, variants, and variant items
- Manage categories, sub-categories, and brands with status and featured toggles
- Manage flash sales: set end dates, add or remove products, toggle item status
- Create and manage coupon codes with discount type, quantity limits, date ranges, and max-use rules
- Manage homepage sliders and top banners with status and display order control
- View all orders and monitor status changes across all vendors
- Update admin profile info, avatar, and password

## 3. AI / ML Integrations

### Recommendation Service

The platform connects to a FastAPI recommendation service to display personalized product suggestions based on tracked user interactions (clicks, wishlist adds, cart adds, and star ratings). Three recommendation models are supported:

1. ComiRec — driven by recent clicks and wishlist activity, shown as "Continue Exploring Your Style"
2. Two-Tower Model — driven by clicks, wishlist, cart, and ratings, shown as "Personalized Recommendations"
3. Bert4Rec — a sequence-aware model that considers the order of user interactions

Recommendation results are cached per user (15-minute TTL) and refreshed when interaction history changes.

Pages never wait for the recommendation service. The home, product and cart pages render first and show a skeleton where each recommendation section goes; the browser then loads the section from `GET /recommendations/{home|similar/{id}|for-you|cart}` (`RecommendationController`, `RecommendationSectionService`). If the service fails or finds nothing, the section is hidden. Similar products are cached for a day per product, and calls to the service time out after 3 seconds. Guests and shoppers without interactions see the log-in hint on the home page right away.

### AI Shopping Assistant

The platform connects to a FastAPI AI assistant that uses an LLM, LangChain tool-calling logic, and RAG over store-policy documents to answer product and customer-support questions. The assistant is accessible via a chat widget on the frontend and is backed by a knowledge base of policy documents stored in the database.

Conversations are kept in Redis (`app/Services/Chat/ChatMemoryService.php`) for 7 days after the last message. The browser holds only an encrypted, httpOnly `bot_conversation` cookie with the conversation UUID, so the chat survives reloads and page changes. Redis keeps the last 100 messages and the last 20 go to the AI with each request, the chat box redraws the history when opened, and "New chat" deletes it. A conversation started as a guest is claimed by the account that logs in, and other accounts cannot load it.

For a whole category with no details ("do you have clothes?", "cosmetics"), the assistant asks which kind and the chat box shows the category's subcategories as buttons, built from the database. A click calls `POST /bot-chat/browse`, which searches that subcategory directly in Laravel (no AI call) and saves it to the conversation, so follow-ups like "which one is cheaper?" work.

The assistant can also manage the shopper's cart ("show my cart", "add the second one", "remove the hoodie"). For each chat message from a logged-in shopper, `ChatCartService` creates a cart-only Sanctum token that lasts 5 minutes, sends it to the AI service, and deletes it once the answer arrives; guests get a "Log in" button instead. Cart rows are shown as cart cards (variants, quantity, line total, subtotal) and the navbar cart count updates. When a change needs the shopper's OK (an interpreted request, a partial name, several rows, or emptying the cart), the answer shows Confirm/Cancel buttons: a click calls `POST /bot-chat/confirm`, which carries out the saved action in Laravel (no AI call). A pending action is valid only for the very next message, and typing "yes" also confirms it. Logging in starts a new chat (`App\Listeners\ResetChatOnLogin`).

**Demo codes for presentations:** typing a code such as `v1` as the whole chat message replaces it with a prepared question from `config/chat_demo.php`, and the presenter just presses Enter. Codes are the presenter's first initial plus the question's order (e.g. `a1`, `b2`); add a teammate's questions there. Up to 9 per person, because `v1` expands as soon as it is typed.

Codes also work in two other places: `a1`/`a2` in the navbar search bar become the product of Arjun's matching question (`searches`), and `b0` in the log-in email field fills in a demo account (`logins`, read from `CHAT_DEMO_B0_EMAIL` and `CHAT_DEMO_B0_PASSWORD` in `.env`).

Demo answers are cached by `App\Services\Chat\DemoAnswerCache`. The first live AI answer to each demo question is saved forever, and later sends replay it after a short pause (`cached_reply_delay_ms`) without calling the AI. An answer that used the cart is replayed only when the shopper's cart looks exactly like it did when it was saved, and the replay makes the same cart change (a waiting add shows its Confirm button again). Otherwise the AI runs live as usual. Demo searches save their Meilisearch result ids the same way. Run `php artisan chat-demo:forget` to save fresh answers, e.g. after changing a question.

Price-match demo codes (`j1`, `j3`) are pinned instead: `price_matches` in `config/chat_demo.php` holds the competitor listing found earlier with Tavily, which can find a different listing on each search. Replaying the code skips the AI and Tavily and sends that listing to `PriceMatchService::decide()`, so the store's rules, the deadline and the cards are real. The shopper's earlier price matches for that product are deleted first, so a rehearsal never turns the demo into "already matched".

Stock questions about a specific product ("is the iPhone 16 Pro Max in stock?", "when will it be back?") are answered by the Inventory Agent. The AI service returns those products as `stock_product_ids`, and their chat cards show a colored stock line from `ProductRestockService::stockLabels()` (the same `partials/stock-label` pill as the product page): "120 in stock", "Only 4 left · more arriving Dec 18, 2026" (10 or fewer), or "Out of stock · back Jan 20, 2027" / "no restock scheduled". The ids are saved with the message, so the line stays when the chat history is redrawn.

### AI Product Search API

A REST endpoint (`/api/ai/products/search`) allows the AI assistant to query products by keyword, category, sub-category, brand, price range, and product type. The endpoint is throttled at 60 requests per minute.

### AI Product Availability API

`/api/ai/products/availability?name=...` or `?product_id=...` returns stock and current price. With an optional `quantity` it also returns `requested_quantity` and `enough_in_stock`. An exact name is matched in the database first; otherwise Meilisearch finds partial matches (typo and plural tolerant, every word must match), falling back to a database `LIKE` search when Meilisearch is off or fails.

### AI Product Restock API

`/api/ai/products/restock?name=...` or `?product_id=...` (optional `quantity`) returns a product's current stock and its next scheduled delivery from the `product_restocks` table (`expected_date`, `quantity`), plus whether stock plus the delivery covers the requested quantity. Past, received and cancelled deliveries are ignored; without a scheduled delivery `restock` is `null` with a message, never a made-up date. Name lookup works like the availability API. Demo data: `php artisan db:seed --class=RestockDemoSeeder`.

### AI Product Details API

`/api/ai/products/details?product_id=...` or `?name=...` returns a product's full name, brand, category, SKU, prices (sale-aware), stock, image URL and link, e.g. for a price-match agent. Name lookup works like the availability API (exact first, then Meilisearch partial matches).

### Cart (database) and AI Cart API

Carts are stored in the `cart_items` table (one row per product and variant choice), so the website and AI agents share the same cart. `App\Services\CartService` holds the cart rows (add, set quantity, remove, select for checkout); prices are computed on the server and `is_selected` marks the items ticked for checkout. It uses `StockService` (stock checks, and taking stock when an order is placed), `VariantService` (which sizes/colors can be picked) and `CouponService` (the coupon applied at checkout). Placing an order locks the products, checks stock again and reduces it in the same database transaction as the order, so two shoppers cannot buy the same last units; card payments are checked before going to Stripe.

AI agents use the cart through Sanctum tokens that only allow cart actions and expire after 7 days:

| Method | Endpoint | Purpose |
|---|---|---|
| POST | `/api/ai/cart/token` | Shopper email and password return a cart token (5 per minute) |
| GET | `/api/ai/cart` | List the cart with totals |
| POST | `/api/ai/cart/items` | Add by `product_id` or `name`, with `quantity` and `variants` |
| PATCH | `/api/ai/cart/items/{cart_item_id}` | Set an item to an exact `quantity` (1-100) |
| DELETE | `/api/ai/cart/items/{cart_item_id}` | Remove an item, or lower it with `quantity` |

### Price Match (AI Price Match API)

`POST /api/ai/price-match` takes the evidence the ML Price Match Agent found (`product_id`, `retailer_url`, `title`, `price`, optional `condition`, `description`, `image_url`) with the shopper's per-message cart token (`auth:sanctum` + `abilities:cart`, 20 requests per minute). **The store decides, not the AI**: `PriceMatchService` checks the rules in `config/price_match.php` and saves every decision in the `price_matches` table:

| Rule | Default |
|---|---|
| Biggest gap matched | 20% of our price (`max_gap_percent`) |
| Competitor item | new only; "renewed", "refurbished", "used", "open box", "pre-owned" are refused |
| Retailers | an accepted list of major US retailers, by domain |
| Approved price | the competitor's price, for 24 hours and one order (`valid_hours`) |
| Limits | one approved match per product per 30 days (`cooldown_days`), 3 requests a day (`daily_requests`, set `PRICE_MATCH_DAILY_REQUESTS` to raise it for testing) |

The reply has `status` (approved/refused), `reason` (e.g. `matched`, `already_matched`, `gap_too_large`, `not_new`, `retailer_not_accepted`, `not_lower`, `out_of_stock`, `recently_matched`, `too_many_requests`), a `message` for the shopper with the reason (and the order deadline in Eastern time when approved), and `price_match_id`. An approved price applies automatically: `CartItem::unitPrice()` uses it, so the cart, checkout, Stripe and the order all charge it, and the cart page shows a "Price matched" badge. Placing an order fills `order_id`, so it covers one order. In the chat, `partials/bot_price_match_cards` shows our item and the retailer's item side by side (the retailer's photo, or ours labeled "Photo from our store"; no retailer link), the decision, and **Add to cart** (adds 1, reusing the chat Confirm flow) or **Go to cart** when the item is already in the cart. Price-match answers are never cached as demo answers, because each one is a new store decision.

## 4. Tech Stack

- Backend: Laravel, PHP
- Frontend: Blade, Tailwind CSS, jQuery
- Database: MySQL
- Queue: RabbitMQ
- Real-time: Pusher (private channel broadcasting)
- Payment: Stripe (Laravel Cashier)
- AI / ML Services: FastAPI (recommendation models and AI assistant)
- Deployment: Railway

<!-- ## 5. System Architecture

(Coming soon) -->

## 5. Screenshots / Demo
1. Login Page
    ![Login Page](./public/screenshots/02-category-page.png)

2. Homepage

    ![Homepage](./public/screenshots/01-homepage.png)


3. Category browsing page
    ![Category Browsing Page](./public/screenshots/10-ai-gift-recommendation.png)


4. Search results page
    ![Product Search Page](./public/screenshots/09-login-page.png)


5. Product details page
    ![Product details page](./public/screenshots/03-search-page.png)


6. Cart page
   ![Cart page](./public/screenshots/04-product-details-page.png)


7. Checkout page

   ![Checkout page](./public/screenshots/06-checkout-page.png)
   ![Checkout page](./public/screenshots/07-order-details-page.png)


8. Order details page
   ![Order Detail Page](./public/screenshots/08-customer-address-page.png)



9. Customer-vendor real-time chat page

    ![Vendor Chat](./public/screenshots/12-ai-chatbot-homepage-support.png)

    ![Vendor Chat](./public/screenshots/13-ai-iphone-recommendation.png)
10. Agentic RAG AI 

    ![Agentic RAG AI](./public/screenshots/14-homepage-hero-banner.png)


  
11. AI shopping assistant response page
    ![AI chatbot product suggestion](./public/screenshots/15-ai-dior-recommendation.png)
    ![AI chatbot product suggestion](./public/screenshots/16-ai-hoodie-recommendation.png)
    ![Customer profile page](./public/screenshots/17-customer-profile-page.png)
    ![AI chatbot product suggestion](./public/screenshots/20-vendor-chat-dashboard-page.png)
    ![AI chatbot product suggestion](./public/screenshots/18-customer-vendor-chat-page.png)
    ![AI chatbot product suggestion](./public/screenshots/19-checkout-payment-method-page.png)


12. Update Account Page
    ![Update Address](./public/screenshots/05-cart-page.png)
    ![Update Account](./public/screenshots/11-ai-watch-recommendation.png)

13. Vendor Manage Product Page
    ![Update Account](./public/screenshots/vendor-product.png)
14. Vendor Create Product Page
    ![Update Account](./public/screenshots/vendor-create-product.png)
15. Vendor Invoice Page
    ![Update Account](./public/screenshots/vendor-invoice.png)
16. Admin Dashboard Page
    ![Update Account](./public/screenshots/admin-dashboard.png)
17. Admin Sub Category Manage Page
    ![Update Account](./public/screenshots/admin-sub-category-manage.png)
18. Admin Category Manage Page
    ![Update Account](./public/screenshots/admin-category-manage.png)
19. Admin Slider Manage Page
    ![Update Account](./public/screenshots/admin-slider-manage.png)
20. Admin Coupon Manage Page
    ![Update Account](./public/screenshots/admin-coupon-manage.png)
21. Admin Flash Sale Manage Page
    ![Update Account](./public/screenshots/admin-flash-sale.png)
16. Admin Brand Manage Page
    ![Update Account](./public/screenshots/admin-brand-manage.png)
16. Admin User Manage Page
    ![Update Account](./public/screenshots/admin-user.png)
## 6. How to Run Locally

1. Clone the repository

   ```bash
   git clone https://github.com/Vu-Tran-1611/onlineshop.git
   cd onlineshop
   ```

2. Install PHP dependencies

   ```bash
   composer install
   ```

3. Install Node dependencies and build assets

   ```bash
   npm install
   npm run build
   ```

4. Create and configure the environment file

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

   Update `.env` with your database, Stripe, Pusher, mail, and FastAPI service credentials:

   ```bash
   # Database
   DB_HOST=127.0.0.1
   DB_DATABASE=onlineshop
   DB_USERNAME=your_db_user
   DB_PASSWORD=your_db_password

   # Stripe
   STRIPE_KEY=your_stripe_publishable_key
   STRIPE_SECRET=your_stripe_secret_key

   # Pusher
   PUSHER_APP_ID=your_pusher_app_id
   PUSHER_APP_KEY=your_pusher_key
   PUSHER_APP_SECRET=your_pusher_secret
   PUSHER_APP_CLUSTER=your_cluster

   # Queue (RabbitMQ)
   QUEUE_CONNECTION=rabbitmq
   RABBITMQ_HOST=localhost
   RABBITMQ_PORT=5672

   # FastAPI services (ml-recommendation-service)
   PYTHON_API_URL=http://127.0.0.1:8000/api
   AI_SERVICE_KEY=same_value_as_ml_service_AI_SERVICE_KEY
   AI_SERVICE_RATE_LIMIT=600

   # Search (Meilisearch). Leave SCOUT_DRIVER unset to fall back to MySQL LIKE search
   SCOUT_DRIVER=meilisearch
   SCOUT_QUEUE=true
   MEILISEARCH_HOST=http://127.0.0.1:7700
   MEILISEARCH_KEY=your_local_master_key
   # Used by Meilisearch to embed products for hybrid (keyword + meaning) search
   OPENAI_API_KEY=your_openai_api_key

   # Mail
   MAIL_MAILER=smtp
   MAIL_HOST=your_mail_host
   MAIL_USERNAME=your_mail_username
   MAIL_PASSWORD=your_mail_password
   ```

5. Run database migrations and seeders

   ```bash
   php artisan migrate --seed
   ```

6. Start RabbitMQ, Meilisearch and Redis

   Open Docker Desktop. The `onlineshop_rabbitmq`, `onlineshop_meilisearch` and `onlineshop_redis` containers start on their own.

   First time only, create the Redis container for chat memory (port 6380, set `REDIS_CLIENT=predis`, `REDIS_HOST=127.0.0.1`, `REDIS_PORT=6380` in `.env`):

   ```bash
   docker run -d --name onlineshop_redis --restart unless-stopped -p 6380:6379 redis:7-alpine
   ```

   First time only, create the Meilisearch container (data is kept in the `onlineshop_meili_data` volume):

   ```bash
   docker run -d --name onlineshop_meilisearch --restart unless-stopped -p 7700:7700 \
     -v onlineshop_meili_data:/meili_data -e MEILI_MASTER_KEY=your_local_master_key \
     getmeili/meilisearch:v1.58.0
   ```

   Then push the index settings and import the products (the queue worker must be running):

   ```bash
   php artisan scout:sync-index-settings
   php artisan scout:import "App\Models\Product"
   ```

   `scout:sync-index-settings` also sends the OpenAI embedder, and Meilisearch then embeds every product for hybrid search. Run it again after changing `config/scout.php`.

   Product changes are synced to Meilisearch through the queue. After changing PHP code, restart the queue worker so it loads the new code.

7. Start the servers, each in its own terminal

   ```bash
   # Website
   php artisan serve --port=8001

   # AI API for the ML service
   php artisan serve --port=8004

   # Queue worker (emails use the "emails" queue)
   php artisan queue:work rabbitmq --queue=default,emails
   ```

   `php artisan serve` handles one request at a time. The chatbot request on 8001 waits for the ML service, which calls Laravel back for product search, so the ML service needs its own server on 8004 (`LARAVEL_API_URL=http://localhost:8004` in the ML service `.env`).

   Then start the ML service from `ml-recommendation-service`:

   ```bash
   uvicorn app.main:app --reload
   ```

8. Access the application

   - Frontend: http://127.0.0.1:8001
   - Admin panel: http://127.0.0.1:8001/admin
   - Vendor panel: http://127.0.0.1:8001/vendor

## 7. Production (Railway)

| Service | Role |
|---|---|
| `onlineshop` | Website (`$PORT`) and AI API for the ML service (port 8081) |
| `onlineshop-worker` | Queue worker (`php artisan queue:work rabbitmq --queue=default,emails`), restart policy ALWAYS. Variables reference `onlineshop` |
| `Meilisearch` | Search index (`getmeili/meilisearch:v1.58.0`), volume at `/meili_data`, private network only |
| `Redis` | Chat memory (`redis:8.2`), volume at `/data`, private network only |
| `MySQL`, `RabbitMQ` | Database and queue broker |
| `ecommerce-recommendation-system` | ML service (recommendations and chatbot) |

Search settings on `onlineshop`: `SCOUT_DRIVER=meilisearch`, `SCOUT_QUEUE=true`, `MEILISEARCH_HOST` and `MEILISEARCH_KEY` (references to the Meilisearch service), `OPENAI_API_KEY` (reference to the ML service). Removing `SCOUT_DRIVER` falls back to MySQL search.

Chat memory settings on `onlineshop`: `REDIS_CLIENT=predis`, `REDIS_HOST`, `REDIS_PORT` and `REDIS_PASSWORD` (references to the Redis service). If Redis is down the chat still answers, without memory.

Rebuild the search index (the config is cached in the container, so clear it first):

```bash
railway ssh --service onlineshop "php artisan config:clear && SCOUT_QUEUE=false php artisan scout:sync-index-settings && SCOUT_QUEUE=false php artisan scout:import 'App\\Models\\Product'; php artisan config:cache"
```

Production's migration history is missing `create_knowledge_base_documents_table`, so run new migrations with `--path`.

## 8. Future Improvements

- Clickable subcategory badges in the chatbot
- Add more login methods (Google, Facebook OAuth)
- Add mobile app support

## 9. License

This project is licensed under the MIT License - see the Laravel framework license for details.
