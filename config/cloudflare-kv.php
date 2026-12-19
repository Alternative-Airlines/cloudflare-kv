<?php

return [
    'account_id' => env('CLOUDFLARE_ACCOUNT_ID', ''),
    'bearer_token' => env('CLOUDFLARE_BEARER_TOKEN', ''),
    'namespace_id' => env('CLOUDFLARE_NAMESPACE_ID', ''),

    // Seconds to wait for a Cloudflare API response before giving up.
    'timeout' => (int) env('CLOUDFLARE_KV_TIMEOUT', 15),
];
