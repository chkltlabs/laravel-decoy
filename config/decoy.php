<?php

return [
    'mode' => env('DECOY_MODE', 'observe'),
    'store' => env('DECOY_STORE'),
    'key' => env('DECOY_KEY'),
    'threshold' => 3,
    'categories' => 2,
    'window' => 600,
    'cooldown' => 900,
    'ttl' => 300,
];
