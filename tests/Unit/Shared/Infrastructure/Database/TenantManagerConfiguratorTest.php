<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Database;

use App\Shared\Application\Exception\TenantNotResolvedException;
use App\Shared\Infrastructure\Database\TenantManagerConfigurator;
use App\Shared\Infrastructure\Filter\TenantFilter;
use App\Tests\Unit\Shared\Infrastructure\TenantFilterTestCase;
use Doctrine\Bundle\DoctrineBundle\ManagerConfigurator;

final class TenantManagerConfiguratorTest extends TenantFilterTestCase
{
    public function testGivesANewManagerTheCurrentTenant(): void
    {
        $this->resolveTestTenant();

        $this->configure();

        $this->assertSame(self::TENANT_UUID, $this->activeTenant());
    }

    public function testKeepsTheFilterEnabledWithoutATenant(): void
    {
        $this->tenantIdResolver->method('resolve')
            ->willThrowException(new TenantNotResolvedException());

        $this->configure();

        $this->assertNull($this->activeTenant());
        $this->assertTrue(
            $this->entityManager->getFilters()->isEnabled(TenantFilter::NAME)
        );
    }

    private function configure(): void
    {
        $inner = $this->createMock(ManagerConfigurator::class);
        $inner->expects($this->once())->method('configure')->with($this->entityManager);

        (new TenantManagerConfigurator($inner, $this->activator()))
            ->configure($this->entityManager);
    }
}
