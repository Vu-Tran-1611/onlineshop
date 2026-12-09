<?php

// Store rules for price matching; the AI only gathers the evidence, these rules decide
return [
    // Biggest gap the store matches, in percent of our price (bigger gaps usually mean a different or used item)
    'max_gap_percent' => 20,

    // How long an approved price lasts; it covers one order
    'valid_hours' => 24,

    // Timezone for the "order by" time shown to shoppers
    'timezone' => 'America/New_York',

    // One approved match per product per shopper in this many days
    'cooldown_days' => 30,

    // Price-match requests a shopper can make per day (raise PRICE_MATCH_DAILY_REQUESTS for testing)
    'daily_requests' => (int) env('PRICE_MATCH_DAILY_REQUESTS', 3),

    // Retailers we match, by website domain
    'retailers' => [
        'amazon.com' => 'Amazon',
        'walmart.com' => 'Walmart',
        'target.com' => 'Target',
        'bestbuy.com' => 'Best Buy',
        'costco.com' => 'Costco',
        'samsclub.com' => "Sam's Club",
        'apple.com' => 'Apple',
        'samsung.com' => 'Samsung',
        'newegg.com' => 'Newegg',
        'bhphotovideo.com' => 'B&H Photo',
        'gamestop.com' => 'GameStop',
        'macys.com' => "Macy's",
        'kohls.com' => "Kohl's",
        'nordstrom.com' => 'Nordstrom',
        'nike.com' => 'Nike',
        'ulta.com' => 'Ulta Beauty',
        'sephora.com' => 'Sephora',
        'kroger.com' => 'Kroger',
    ],

    // Words that mark a listing as not new
    'not_new_words' => ['renewed', 'refurbished', 'used', 'open box', 'open-box', 'pre-owned', 'preowned'],
];
