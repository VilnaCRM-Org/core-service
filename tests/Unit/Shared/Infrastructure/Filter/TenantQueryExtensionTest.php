<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Filter;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use App\Shared\Infrastructure\Filter\TenantQueryExtension;
use App\Tests\Unit\Shared\Infrastructure\TenantFilterTestCase;
use Doctrine\ORM\QueryBuilder;

final class TenantQueryExtensionTest extends TenantFilterTestCase
{
    private TenantQueryExtension $extension;
    private QueryBuilder $queryBuilder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolveTestTenant();
        $this->extension = new TenantQueryExtension($this->activator());
        $this->queryBuilder = new QueryBuilder($this->entityManager);
    }

    public function testActivatesTheTenantForACollection(): void
    {
        $this->extension->applyToCollection(
            $this->queryBuilder,
            new QueryNameGenerator(),
            'Entity'
        );

        $this->assertSame(self::TENANT_UUID, $this->activeTenant());
    }

    public function testActivatesTheTenantForAnItem(): void
    {
        $this->extension->applyToItem(
            $this->queryBuilder,
            new QueryNameGenerator(),
            'Entity',
            []
        );

        $this->assertSame(self::TENANT_UUID, $this->activeTenant());
    }
}
