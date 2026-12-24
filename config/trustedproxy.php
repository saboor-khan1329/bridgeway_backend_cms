<?php

return [
    // Add the actual reverse proxy or load balancer addresses in production.
    // Never use '*' on an internet-accessible application.
    'proxies' => env('APP_TRUSTED_PROXIES', '127.0.0.1,::1'),
];
