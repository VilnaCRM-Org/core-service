<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Infrastructure\Repository;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Infrastructure\Repository\OrmRecentCustomerRepository;
use App\Tests\Unit\UnitTestCase;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;

final class OrmRecentCustomerRepositoryTest extends UnitTestCase
{
    public function testHandsOutTheRecentCustomersWithoutKeepingThem(): void
    {
        $since = new DateTimeImmutable('2026-01-01T00:00:00+00:00');
        $customer = $this->createMock(Customer::class);
        $query = $this->createMock(Query::class);
        $query->method('setParameters')->willReturnSelf();
        $query->method('setFirstResult')->willReturnSelf();
        $query->method('setMaxResults')->willReturnSelf();
        $query->method('toIterable')->willReturn([$customer]);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $queryBuilder = new QueryBuilder($entityManager);
        $entityManager->method('createQueryBuilder')->willReturn($queryBuilder);
        $entityManager->expects($this->once())
            ->method('createQuery')
            ->with(sprintf(
                'SELECT customer FROM %s customer WHERE customer.updatedAt >= :since',
                Customer::class
            ))
            ->willReturn($query);
        $entityManager->expects($this->once())->method('detach')->with($customer);

        $customers = (new OrmRecentCustomerRepository($entityManager))->findUpdatedSince($since);

        $this->assertSame([$customer], iterator_to_array($customers, false));
        $parameter = $queryBuilder->getParameter('since');
        $this->assertSame($since, $parameter?->getValue());
        $this->assertSame(Types::DATETIMETZ_IMMUTABLE, $parameter?->getType());
    }
}
