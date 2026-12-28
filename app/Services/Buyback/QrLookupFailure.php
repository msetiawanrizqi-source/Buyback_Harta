<?php

namespace App\Services\Buyback;

enum QrLookupFailure: string
{
    case NotFound = 'not_found';
    case UnsupportedLookup = 'unsupported_lookup';
    case AuthError = 'auth_error';
    case UpstreamTimeout = 'upstream_timeout';
    case InvalidResponse = 'invalid_response';
}
