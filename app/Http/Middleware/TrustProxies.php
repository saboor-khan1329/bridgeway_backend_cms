<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /** Trust only the addresses configured in config/trustedproxy.php. */
    protected $proxies = null;

    /**
     * The proxy may report the client IP and scheme, but it must not be able
     * to replace the Host header used to generate admin links and redirects.
     *
     * @var int
     */
    protected $headers = Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO;
}
