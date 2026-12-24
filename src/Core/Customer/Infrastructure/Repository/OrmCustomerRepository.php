<?php

declare(strict_types=1);

namespace App\Core\Customer\Infrastructure\Repository;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Exception\CustomerEmailAlreadyUsedException;
use App\Core\Customer\Domain\Exception\CustomerReferenceNotFoundException;
use App\Core\Customer\Domain\Repository\CustomerStreamRepositoryInterface;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\DoctrineType\UlidDbalType;
use App\Shared\Infrastructure\Transformer\UlidTransformer;
use App\Shared\Infrastructure\Validator\UlidValidator;
use Doctrine\DBAL\Exception\ConstraintViolationException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;
use InvalidArgumentException;
use Throwable;

/**
 * PostgreSQL Customer Repository
 *
 * Responsibilities:
 * - Database persistence operations ONLY
 * - NO caching logic (handled by CachedCustomerRepository decorator)
 *
 * Every query is limited to the current tenant by TenantFilter.
 *
 * @extends BaseRepository<Customer>
 */
final class OrmCustomerRepository extends BaseRepository implements
    CustomerStreamRepositoryInterface
{
    private const STREAM_BATCH_SIZE = 100;

    public function __construct(
        ManagerRegistry $registry,
        UlidValidator $ulidValidator,
        UlidTransformer $ulidTransformer,
        private readonly TenantIdResolverInterface $tenantIdResolver
    ) {
        parent::__construct(
            $registry,
            Customer::class,
            $ulidValidator,
            $ulidTransformer
        );
    }

    /**
     * Find customer by email (database only, no caching)
     */
    public function findByEmail(string $email): ?Customer
    {
        return $this->findOneByCriteria(['email' => strtolower($email)]);
    }

    /**
     * Stream every customer of the tenant in ULID order.
     *
     * It reads one page after the other instead of holding a server-side
     * cursor, which a transaction-mode connection pooler cannot keep open.
     * A failed save in between replaces the entity manager, so a customer that
     * is no longer managed is loaded again before it is handed out.
     *
     * @return iterable<Customer>
     */
    public function findAllIterable(): iterable
    {
        $lastUlid = null;

        do {
            $customers = $this->findBatchAfter($lastUlid);
            $isLastBatch = count($customers) < self::STREAM_BATCH_SIZE;

            foreach ($customers as $customer) {
                $lastUlid = $customer->getUlid();

                yield from $this->managed($customer);
            }

            array_walk($customers, $this->getEntityManager()->detach(...));
        } while (! $isLastBatch);
    }

    public function findFresh(
        mixed $id,
        int $lockMode = 0,
        ?int $lockVersion = null
    ): ?object {
        return $this->find($id, $lockMode, $lockVersion);
    }

    /**
     * Delete a customer. A detached one, for example from the cache, is loaded
     * again first; one that is already gone needs no work.
     */
    public function delete(object $entity): void
    {
        if (! $entity instanceof Customer) {
            throw new InvalidArgumentException('Expected Customer instance.');
        }

        $managedCustomer = $this->getEntityManager()->contains($entity)
            ? $entity
            : $this->find($entity->getUlid());

        if ($managedCustomer !== null) {
            parent::delete($managedCustomer);
        }
    }

    public function deleteByEmail(string $email): void
    {
        $customer = $this->findByEmail($email);

        if (! $customer instanceof Customer) {
            return;
        }

        $this->delete($customer);
    }

    public function deleteById(mixed $id): void
    {
        $customer = $this->find($id);

        if (! $customer instanceof Customer) {
            return;
        }

        $this->delete($customer);
    }

    /**
     * @return array<string, object>
     */
    protected function identifier(Ulid $ulid): array
    {
        return [
            'tenantId' => $this->tenantIdResolver->resolve(),
            'ulid' => $ulid,
        ];
    }

    protected function constraintException(
        ConstraintViolationException $exception
    ): Throwable {
        if ($exception instanceof UniqueConstraintViolationException) {
            return new CustomerEmailAlreadyUsedException();
        }

        return $exception instanceof ForeignKeyConstraintViolationException
            ? new CustomerReferenceNotFoundException()
            : $exception;
    }

    /**
     * @return array<int, Customer>
     */
    private function managed(Customer $customer): array
    {
        return array_filter([
            $this->getEntityManager()->contains($customer)
                ? $customer
                : $this->find($customer->getUlid()),
        ]);
    }

    /**
     * @return list<Customer>
     */
    private function findBatchAfter(?string $lastUlid): array
    {
        $queryBuilder = $this->createQueryBuilder('customer')
            ->orderBy('customer.ulid', 'ASC')
            ->setMaxResults(self::STREAM_BATCH_SIZE);

        if ($lastUlid !== null) {
            $queryBuilder
                ->andWhere('customer.ulid > :lastUlid')
                ->setParameter('lastUlid', $lastUlid, UlidDbalType::NAME);
        }

        return $queryBuilder->getQuery()->getResult();
    }
}
