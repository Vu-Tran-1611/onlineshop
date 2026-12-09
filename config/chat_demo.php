<?php

// Prepared questions for the class presentation demo.
// Typing a code (e.g. "v1") as the whole chat message replaces it with the question; the presenter then presses Enter.
// Codes are the presenter's first initial + the question's order; "b0" logs in, and search bar codes find the product first.
return [
    'questions' => [
        // Vu: Product Search + Store Policy agents in one question (meaning-based search and the contact email)
        'v1' => "My niece's birthday is next weekend, and she's obsessed with cute, cuddly characters she can hug at night, "
            . "so it should be something big, not a small keychain. She's also a big fan of the Toy Story movies. "
            . 'What could I get her, and what is the best email to contact if I have questions about the item?',

        // Blake: Cart Manager agent (needs the b0 log in first)
        'b1' => 'I am going on a trip and need some backup portable chargers for my phone. '
            . 'Can you add 2 Apple magnetic battery packs to my cart? Afterward, show me the cart and its total price.',
        'b2' => 'Actually, never mind. I only need 1. Remove 1 Apple magnetic battery pack from the cart.',

        // Arjun: Inventory agent (search the product first with the same code in the search bar)
        'a1' => "I’m planning a party and need 150 Nike Summer Cotton T-Shirts. Do you have enough in stock for my order? "
            . "If not, how many do you currently have, and what’s the price per shirt?",
        'a2' => "I need 10 bags of Takis Fuego Rolled Tortilla Chips for an event, but I’m not sure if you have enough. "
            . 'How many are available right now? If there aren’t enough, when is the next shipment expected, '
            . 'how many units are coming, and will that shipment be enough to fulfill my order?',

        // Jessica: Price Match Agent (log in with b0 first)
        'j1' => 'I was told I could get the Samsung Galaxy A55 cheaper',
        'j2' => 'Do you have an Apple MacBook Pro 14-inch?',
        'j3' => 'You should do better! That laptop at that price, really?!!!',
    ],

    // Navbar search shortcuts; their search results are cached too
    'searches' => [
        'a1' => 'Nike Summer Cotton T-Shirt',
        'a2' => 'Takis Fuego Rolled Tortilla Chips',
    ],

    // Competitor listings for the price-match demo codes, found earlier with Tavily (which can find a
    // different listing each time). Replaying a code skips the AI and sends this listing to the store's
    // rules, so the decision, deadline and cards are real; the shopper's earlier matches for that product
    // are cleared first so the demo starts fresh.
    'price_matches' => [
        // Walmart is higher than our $269: refused, nothing to match
        'j1' => [
            'product_id' => 43,
            'retailer' => 'Walmart',
            'retailer_url' => 'https://www.walmart.com/ip/Samsung-Galaxy-A55-5G-A556E-256GB-Dual-SIM-GSM-Unlocked-Android-Smartphone-Latin-Variant-US-Compatible-LTE-Awesome-Lilac/5601865680',
            'title' => 'Samsung Galaxy A55 5G 256GB Dual-SIM Unlocked Android Smartphone - Awesome Lilac',
            'description' => 'Samsung Galaxy A55 5G 256GB dual-SIM unlocked Android smartphone in Awesome Lilac.',
            'condition' => 'New',
            'price' => 344.99,
            'image_url' => 'https://i5.walmartimages.com/seo/Samsung-Galaxy-A55-5G-256GB-8GB-6-6-GSM-Unlocked-Global-5G-4G-LTE-A556E-DS_82068bd5-b488-4814-843f-55691663b16a.3ad1c9dab9df9b3259358e01377826eb.jpeg',
        ],
        // Apple is $1,599 against our $1,799 (11% lower): approved
        'j3' => [
            'product_id' => 259,
            'retailer' => 'Apple',
            'retailer_url' => 'https://www.apple.com/newsroom/2023/10/apple-unveils-new-macbook-pro-featuring-m3-chips',
            'title' => 'Apple unveils new MacBook Pro featuring M3 chips',
            'description' => '14-inch MacBook Pro with M3 now starts at $1,599.',
            'condition' => 'New',
            'price' => 1599,
            'image_url' => 'https://www.apple.com/newsroom/images/2023/10/apple-unveils-new-macbook-pro-featuring-m3-chips/tile/Apple-MacBook-Pro-2up-231030.jpg.og.jpg?202608191820',
        ],
    ],

    // Log-in page shortcuts; credentials come from .env so they stay out of git
    'logins' => [
        'b0' => [
            'email' => env('CHAT_DEMO_B0_EMAIL'),
            'password' => env('CHAT_DEMO_B0_PASSWORD'),
        ],
    ],

    // Wait before showing a saved answer, so it does not pop up instantly
    'cached_reply_delay_ms' => 1500,
];
