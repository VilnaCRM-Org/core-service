<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Filter;

use App\Shared\Application\Exception\TenantNotResolvedException;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\ValueObject\TenantId;
use App\Shared\Infrastructure\Transformer\UlidTransformer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Filter\SQLFilter;

final readonly class TenantFilterActivator
{
    public function __construct(
        private TenantIdResolverInterface $tenantIdResolver,
        private UlidTransformer $ulidTransformer
    ) {
    }

    /**
     * Points the tenant filter at the current tenant.
     *
     * The old parameter is dropped first: if there is no tenant, the filter
     * stays enabled without one, and every tenant query fails.
     *
     * @throws TenantNotResolvedException
     */
    public function activate(EntityManagerInterface $entityManager): void
    {
        $filter = $this->enableWithoutTenant($entityManager);

        $this->assignTenant($filter, $this->tenantIdResolver->resolve());
    }

    /**
     * For work that may run outside a tenant: the filter then stays enabled
     * without a tenant, so a query on a tenant table still fails.
     */
    public function activateIfResolved(EntityManagerInterface $entityManager): void
    {
        $filter = $this->enableWithoutTenant($entityManager);
        $tenantId = $this->currentTenant();

        if ($tenantId !== null) {
            $this->assignTenant($filter, $tenantId);
        }
    }

    private function enableWithoutTenant(EntityManagerInterface $entityManager): SQLFilter
    {
        $filters = $entityManager->getFilters();

        if ($filters->isEnabled(TenantFilter::NAME)) {
            $filters->disable(TenantFilter::NAME);
        }

        return $filters->enable(TenantFilter::NAME);
    }

    private function assignTenant(SQLFilter $filter, TenantId $tenantId): void
    {
        $filter->setParameter(
            TenantFilter::PARAMETER,
            $this->ulidTransformer->toDatabaseValue((string) $tenantId)
        );
    }

    private function currentTenant(): ?TenantId
    {
        try {
            return $this->tenantIdResolver->resolve();
        } catch (TenantNotResolvedException) {
            return null;
        }
    }
}
