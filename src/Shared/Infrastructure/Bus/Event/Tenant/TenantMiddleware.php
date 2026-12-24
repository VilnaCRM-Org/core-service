<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Tenant;

use App\Shared\Domain\ValueObject\TenantId;
use App\Shared\Infrastructure\Filter\TenantFilterActivator;
use App\Shared\Infrastructure\Resolver\ScopedTenantIdResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

/**
 * Carries the tenant from the sender of a message to the worker that handles it.
 */
final readonly class TenantMiddleware implements MiddlewareInterface
{
    public function __construct(
        private ScopedTenantIdResolver $tenantIdResolver,
        private TenantFilterActivator $activator,
        private EntityManagerInterface $entityManager
    ) {
    }

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        if ($envelope->last(ReceivedStamp::class) === null) {
            return $stack->next()->handle($this->stamp($envelope), $stack);
        }

        return $this->handleReceived($envelope, $stack);
    }

    private function stamp(Envelope $envelope): Envelope
    {
        if ($envelope->last(TenantStamp::class) !== null) {
            return $envelope;
        }

        return $envelope->with(
            new TenantStamp((string) $this->tenantIdResolver->resolve())
        );
    }

    private function handleReceived(
        Envelope $envelope,
        StackInterface $stack
    ): Envelope {
        $stamp = $envelope->last(TenantStamp::class);
        $outerTenant = $this->tenantIdResolver->enter(
            $stamp instanceof TenantStamp ? new TenantId($stamp->getTenantId()) : null
        );

        try {
            $this->activator->activate($this->entityManager);

            return $stack->next()->handle($envelope, $stack);
        } finally {
            $this->tenantIdResolver->enter($outerTenant);
            $this->activator->activateIfResolved($this->entityManager);
        }
    }
}
