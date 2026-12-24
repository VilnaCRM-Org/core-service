<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Resolver;

use App\Shared\Infrastructure\Resolver\CookieAccessTokenResolver;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\HttpFoundation\Request;

final class CookieAccessTokenResolverTest extends UnitTestCase
{
    public function testReadsTheTokenOfTheCookie(): void
    {
        $token = $this->faker->sha256();

        self::assertSame($token, $this->extract(['__Host-auth_token' => $token]));
    }

    public function testFindsNoTokenWithoutTheCookie(): void
    {
        self::assertNull($this->extract(['auth_token' => $this->faker->sha256()]));
    }

    public function testAnEmptyCookieIsNoToken(): void
    {
        self::assertNull($this->extract(['__Host-auth_token' => '']));
    }

    /**
     * @param array<string, string> $cookies
     */
    private function extract(array $cookies): ?string
    {
        return (new CookieAccessTokenResolver())->extractAccessToken(new Request(cookies: $cookies));
    }
}
