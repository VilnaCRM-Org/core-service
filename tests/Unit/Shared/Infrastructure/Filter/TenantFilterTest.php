<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Filter;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Entity\CustomerType;
use App\Shared\Infrastructure\Filter\TenantFilter;
use App\Tests\Unit\UnitTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use InvalidArgumentException;

final class TenantFilterTest extends UnitTestCase
{
    private const string UUID = '0194fa8e-c23b-0000-0000-000000000000';

    public function testLimitsATenantTable(): void
    {
        $filter = $this->filter();
        $filter->setParameter(TenantFilter::PARAMETER, self::UUID);

        $this->assertSame(
            sprintf("t0.tenant_id = '%s'", self::UUID),
            $filter->addFilterConstraint($this->tenantTable(), 't0')
        );
    }

    public function testLeavesAReferenceTableAlone(): void
    {
        $this->assertSame(
            '',
            $this->filter()->addFilterConstraint(new ClassMetadata(CustomerType::class), 't0')
        );
    }

    public function testRefusesATenantTableWithoutATenant(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->filter()->addFilterConstraint($this->tenantTable(), 't0');
    }

    private function filter(): TenantFilter
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('quote')->willReturnCallback(
            static fn (string $value): string => sprintf("'%s'", $value)
        );
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        return new TenantFilter($entityManager);
    }

    private function tenantTable(): ClassMetadata
    {
        $metadata = new ClassMetadata(Customer::class);
        $metadata->mapField([
            'fieldName' => 'tenantId',
            'columnName' => 'tenant_id',
            'type' => 'string',
        ]);

        return $metadata;
    }
}
