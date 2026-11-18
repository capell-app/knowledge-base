<?php

declare(strict_types=1);

use Illuminate\Support\Env;

return [
    'retention' => [
        'days' => 365,
        'versions_per_article' => 20,
    ],
    'public_path_prefix' => 'docs',
    'public_routes_enabled' => true,
    'default_search_weight' => 50,
    'feedback' => [
        'hash_salt' => Env::get('APP_KEY', 'capell-knowledge-base'),
        'throttle' => '30,1',
        // Distinct visitors that may record feedback on one article version from a single network
        // address. Visitors share an address behind offices and mobile carriers, so each keeps
        // their own vote, but clearing cookies cannot add votes beyond this cap.
        'max_visitors_per_address' => 25,
    ],
];
