<?php

declare(strict_types=1);

namespace App\Core\Customer\Infrastructure\Repository;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Repository\RecentCustomerRepositoryInterface;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * TenantFilter limits the query to the current tenant.
 */
final readonly class OrmRecentCustomerRepository implements RecentCustomerRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return iterable<Customer>
     */
    public function findUpdatedSince(DateTimeImmutable $since): iterable
    {
        $customers = $this->entityManager->createQueryBuilder()
            ->select('customer')
            ->from(Customer::class, 'customer')
            ->where('customer.updatedAt >= :since')
            ->setParameter('since', $since, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->toIterable();

        foreach ($customers as $customer) {
            // The caller only reads it, so a long list needs no memory.
            $this->entityManager->detach($customer);

            yield $customer;
        }
    }
}
