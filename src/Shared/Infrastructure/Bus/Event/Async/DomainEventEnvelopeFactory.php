<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Async;

use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\Bus\Event\DomainEvent;
use App\Shared\Infrastructure\Resolver\ActorIdResolver;

final readonly class DomainEventEnvelopeFactory
{
    public function __construct(
        private TenantIdResolverInterface $tenantIdResolver,
        private ActorIdResolver $actorIdResolver
    ) {
    }

    public function create(DomainEvent $event): DomainEventEnvelope
    {
        return new DomainEventEnvelope(
            eventId: $event->eventId(),
            eventName: $event->eventName(),
            occurredOn: $event->occurredOn(),
            body: $event->toPrimitives(),
            tenantId: (string) $this->tenantIdResolver->resolve(),
            actorId: $this->actorIdResolver->resolve()
        );
    }
}
