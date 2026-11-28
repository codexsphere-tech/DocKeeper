<?php

declare(strict_types=1);

namespace DocKeeper\Security;

use DocKeeper\Exception\UnauthorizedException;
use DocKeeper\Http\Request;

/**
 * Validates secret_key from the request payload against config/app.php.
 * Runs before routing and before any database access.
 */
final class Authenticator
{
    public function __construct(private readonly string $secretKey)
    {
    }

    public function authenticate(Request $request): void
    {
        $provided = $request->input('secret_key');

        if (!is_string($provided) || $provided === '') {
            throw new UnauthorizedException('Unauthorized: secret_key is required.');
        }

        // Constant-time comparison avoids leaking the key through timing.
        if (!hash_equals($this->secretKey, $provided)) {
            throw new UnauthorizedException('Unauthorized: invalid secret_key.');
        }
    }
}
