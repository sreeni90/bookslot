<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

class TrustConfiguredProxies extends TrustProxies
{
    protected $headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO;

    protected function proxies(): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', (string) config('app.trusted_proxies'))),
            fn (string $value) => $value !== '' && ! in_array($value, ['*', '**', 'REMOTE_ADDR'], true),
        ));
    }
}
