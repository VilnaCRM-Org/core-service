<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Async;

use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\ValueObject\TenantId;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelopeFactory;
use App\Shared\Infrastructure\Resolver\ActorIdResolver;
use App\Tests\Unit\Shared\Infrastructure\Bus\Event\Async\Stub\TestDomainEvent;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class DomainEventEnvelopeFactoryTest extends UnitTestCase
{
    public function testAddsTheTenantAndTheUserToTheEvent(): void
    {
        $tenant = '01JKX8XGHV0000000000000000';
        $actor = '018f3f0c-1b2d-7c3e-8f4a-5b6c7d8e9f00';
        $tenants = $this->createMock(TenantIdResolverInterface::class);
        $tenants->method('resolve')->willReturn(new TenantId($tenant));
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser($actor, null), 'main'));

        $envelope = (new DomainEventEnvelopeFactory($tenants, new ActorIdResolver($tokens)))->create(
            new TestDomainEvent('aggregate-1', 'event-1', '2026-12-27T10:00:00+00:00')
        );

        self::assertSame('event-1', $envelope->eventId());
        self::assertSame('test.domain_event', $envelope->eventName());
        self::assertSame('2026-12-27T10:00:00+00:00', $envelope->occurredOn());
        self::assertSame(['aggregateId' => 'aggregate-1'], $envelope->body());
        self::assertSame($tenant, $envelope->tenantId());
        self::assertSame($actor, $envelope->actorId());
    }
}
