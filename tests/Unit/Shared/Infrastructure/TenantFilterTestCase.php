<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Infrastructure\Factory\UlidFactory;
use App\Shared\Infrastructure\Filter\TenantFilter;
use App\Shared\Infrastructure\Filter\TenantFilterActivator;
use App\Shared\Infrastructure\Transformer\UlidTransformer;
use App\Shared\Infrastructure\Validator\UlidValidator;
use App\Tests\Support\TestTenant;
use App\Tests\Unit\UnitTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\FilterCollection;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Uses the real filter collection, so a test sees the tenant that is active.
 */
abstract class TenantFilterTestCase extends UnitTestCase
{
    protected const string TENANT_UUID = '0194fa8e-c23b-0000-0000-000000000000';

    protected EntityManagerInterface&MockObject $entityManager;
    protected TenantIdResolverInterface&MockObject $tenantIdResolver;
    private FilterCollection $filters;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = $this->createMock(Connection::class);
        $connection->method('quote')->willReturnArgument(0);
        $configuration = new Configuration();
        $configuration->addFilter(TenantFilter::NAME, TenantFilter::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->entityManager->method('getConnection')->willReturn($connection);
        $this->entityManager->method('getConfiguration')->willReturn($configuration);
        $this->filters = new FilterCollection($this->entityManager);
        $this->entityManager->method('getFilters')->willReturn($this->filters);
        $this->tenantIdResolver = $this->createMock(TenantIdResolverInterface::class);
    }

    protected function resolveTestTenant(): void
    {
        $this->tenantIdResolver->method('resolve')->willReturn((new TestTenant())->id());
    }

    protected function activator(
        ?TenantIdResolverInterface $tenantIdResolver = null
    ): TenantFilterActivator {
        return new TenantFilterActivator(
            $tenantIdResolver ?? $this->tenantIdResolver,
            new UlidTransformer(new UlidFactory(), new UlidValidator())
        );
    }

    protected function activeTenant(): ?string
    {
        if (! $this->filters->isEnabled(TenantFilter::NAME)) {
            return null;
        }

        $filter = $this->filters->getFilter(TenantFilter::NAME);

        return $filter->hasParameter(TenantFilter::PARAMETER)
            ? $filter->getParameter(TenantFilter::PARAMETER)
            : null;
    }
}
