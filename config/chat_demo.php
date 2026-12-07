<?php

// Prepared questions for the class presentation demo.
// Typing a code (e.g. "v1") as the whole chat message replaces it with the question; the presenter then presses Enter.
// Codes are the presenter's first initial + the question's order; "0" codes are set-up steps (log in, search).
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

        // Arjun: Inventory agent (after the a0 search)
        'a1' => 'When will the Apple iPhone 16 Pro Max Smartphone be restocked?',
    ],

    // Navbar search shortcuts; their search results are cached too
    'searches' => [
        'a0' => 'iPhone 16',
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
