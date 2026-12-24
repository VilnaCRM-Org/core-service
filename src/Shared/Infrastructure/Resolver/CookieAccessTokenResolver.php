<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\AccessToken\AccessTokenExtractorInterface;

/**
 * Browsers hold the access token in the cookie that user-service sets. The gateway refuses its
 * cross-site use and passes it on unchanged.
 */
final readonly class CookieAccessTokenResolver implements AccessTokenExtractorInterface
{
    private const COOKIE = '__Host-auth_token';

    public function extractAccessToken(Request $request): ?string
    {
        $token = $request->cookies->getString(self::COOKIE);

        return $token === '' ? null : $token;
    }
}
