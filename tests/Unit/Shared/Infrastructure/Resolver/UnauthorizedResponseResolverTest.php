<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Resolver;

use App\Shared\Infrastructure\Factory\ApiProblemJsonResponseFactory;
use App\Shared\Infrastructure\Resolver\UnauthorizedResponseResolver;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

final class UnauthorizedResponseResolverTest extends UnitTestCase
{
    public function testAMissingAndARefusedTokenGetTheSameAnswer(): void
    {
        $resolver = new UnauthorizedResponseResolver(new ApiProblemJsonResponseFactory());
        $reason = $this->faker->sentence();

        $missing = $resolver->start(new Request());
        $refused = $resolver->onAuthenticationFailure(new Request(), new AuthenticationException($reason));

        self::assertSame(401, $missing->getStatusCode());
        self::assertSame(401, $refused->getStatusCode());
        self::assertSame($missing->getContent(), $refused->getContent());
        self::assertStringNotContainsString($reason, (string) $refused->getContent());
    }
}
