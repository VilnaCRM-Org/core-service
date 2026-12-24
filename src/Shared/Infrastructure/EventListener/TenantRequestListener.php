<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\EventListener;

use App\Shared\Infrastructure\Filter\TenantFilterActivator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Rejects a business request without a tenant before any query runs.
 */
final readonly class TenantRequestListener
{
    private const GRAPHQL_ROUTE = 'api_graphql_entrypoint';
    private const BUSINESS_NAMESPACE = 'App\\Core\\';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TenantFilterActivator $activator
    ) {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (! $this->needsTenant($event->getRequest())) {
            return;
        }

        $this->activator->activate($this->entityManager);
    }

    private function needsTenant(Request $request): bool
    {
        $attributes = $request->attributes;

        return $attributes->get('_route') === self::GRAPHQL_ROUTE
            || str_starts_with(
                $attributes->getString('_api_resource_class'),
                self::BUSINESS_NAMESPACE
            );
    }
}
