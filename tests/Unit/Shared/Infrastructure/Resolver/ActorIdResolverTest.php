<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Resolver;

use App\Shared\Infrastructure\Resolver\ActorIdResolver;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class ActorIdResolverTest extends UnitTestCase
{
    private const USER_ID = '018f3f0c-1b2d-7c3e-8f4a-5b6c7d8e9f00';

    public function testReturnsTheUserOfTheToken(): void
    {
        self::assertSame(self::USER_ID, $this->resolve(self::USER_ID));
    }

    public function testReturnsNothingWithoutAToken(): void
    {
        self::assertNull((new ActorIdResolver(new TokenStorage()))->resolve());
    }

    public function testReturnsNothingThatIsNotAnId(): void
    {
        foreach (['user@example.com', self::USER_ID . "\n", 'x' . self::USER_ID, strtoupper(self::USER_ID)] as $name) {
            self::assertNull($this->resolve($name));
        }
    }

    private function resolve(string $name): ?string
    {
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser($name, null), 'main'));

        return (new ActorIdResolver($tokens))->resolve();
    }
}
