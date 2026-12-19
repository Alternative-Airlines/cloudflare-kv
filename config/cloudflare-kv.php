<?php

return [
    'account_id' => env('CLOUDFLARE_ACCOUNT_ID', ''),
    'bearer_token' => env('CLOUDFLARE_BEARER_TOKEN', ''),
    'namespace_id' => env('CLOUDFLARE_NAMESPACE_ID', ''),

    // Seconds to wait for each Cloudflare request to finish, including large
    // uploads and downloads. Decimals are allowed; zero or less means the default.
    'timeout' => env('CLOUDFLARE_KV_TIMEOUT', 30),
];
