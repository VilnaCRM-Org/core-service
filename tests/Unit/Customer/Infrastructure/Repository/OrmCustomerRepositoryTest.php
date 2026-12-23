<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Infrastructure\Repository;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Exception\CustomerEmailAlreadyUsedException;
use App\Core\Customer\Domain\Exception\CustomerReferenceNotFoundException;
use App\Core\Customer\Infrastructure\Repository\OrmCustomerRepository;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\DoctrineType\UlidDbalType;
use App\Tests\Support\TestTenant;
use Doctrine\DBAL\Exception\NotNullConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use InvalidArgumentException;
use stdClass;

final class OrmCustomerRepositoryTest extends OrmRepositoryTestCase
{
    private const string ULID = '01JKX8XGHVDZ46MWYMZT94YER4';
    private const int BATCH_SIZE = 100;

    private OrmCustomerRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $tenantIdResolver = $this->createMock(TenantIdResolverInterface::class);
        $tenantIdResolver->method('resolve')->willReturn((new TestTenant())->id());
        $this->repository = new OrmCustomerRepository(
            $this->registry,
            $this->ulidValidator,
            $this->ulidTransformer,
            $tenantIdResolver
        );
    }

    public function testFindUsesTheTenantAndTheUlid(): void
    {
        $customer = $this->customer();
        $this->expectFind($customer);

        $this->assertSame($customer, $this->repository->find(self::ULID));
    }

    /**
     * @dataProvider lockModes
     */
    public function testFindFreshPassesTheLock(int $number, LockMode $lockMode): void
    {
        $customer = $this->customer();
        $this->expectFind($customer, $lockMode, 7);

        $this->assertSame($customer, $this->repository->findFresh(self::ULID, $number, 7));
    }

    /**
     * @return iterable<string, array{int, LockMode}>
     */
    public function lockModes(): iterable
    {
        yield 'none' => [0, LockMode::NONE];
        yield 'optimistic' => [1, LockMode::OPTIMISTIC];
        yield 'pessimistic read' => [2, LockMode::PESSIMISTIC_READ];
        yield 'pessimistic write' => [4, LockMode::PESSIMISTIC_WRITE];
    }

    public function testFindFreshWithoutALock(): void
    {
        $this->expectFind(null);

        $this->assertNull($this->repository->findFresh(self::ULID));
    }

    public function testFindByEmailIgnoresTheCase(): void
    {
        $customer = $this->customer();
        $this->expectLookup(['email' => 'john@example.com'], $customer);

        $this->assertSame($customer, $this->repository->findByEmail('John@Example.COM'));
    }

    public function testDeleteManagedCustomer(): void
    {
        $customer = $this->customer();
        $this->entityManager->method('contains')->with($customer)->willReturn(true);
        $this->entityManager->expects($this->never())->method('find');
        $this->expectRemoved($customer);

        $this->repository->delete($customer);
    }

    public function testDeleteLoadsADetachedCustomerFirst(): void
    {
        $managed = $this->customer();
        $this->entityManager->method('contains')->willReturn(false);
        $this->expectFind($managed);
        $this->expectRemoved($managed);

        $this->repository->delete($this->customer());
    }

    public function testDeleteOfACustomerThatIsGoneDoesNothing(): void
    {
        $this->entityManager->method('contains')->willReturn(false);
        $this->expectFind(null);
        $this->expectNothingRemoved();

        $this->repository->delete($this->customer());
    }

    public function testDeleteRejectsAnotherEntity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected Customer instance.');

        $this->repository->delete(new stdClass());
    }

    public function testDeleteByEmail(): void
    {
        $customer = $this->customer();
        $this->expectLookup(['email' => 'john@example.com'], $customer);
        $this->entityManager->method('contains')->willReturn(true);
        $this->expectRemoved($customer);

        $this->repository->deleteByEmail('john@example.com');
    }

    public function testDeleteByUnknownEmail(): void
    {
        $this->expectLookup(['email' => 'nobody@example.com'], null);
        $this->expectNothingRemoved();

        $this->repository->deleteByEmail('nobody@example.com');
    }

    public function testDeleteById(): void
    {
        $customer = $this->customer();
        $this->expectFind($customer);
        $this->entityManager->method('contains')->willReturn(true);
        $this->expectRemoved($customer);

        $this->repository->deleteById(self::ULID);
    }

    public function testDeleteByUnknownId(): void
    {
        $this->expectFind(null);
        $this->expectNothingRemoved();

        $this->repository->deleteById(self::ULID);
    }

    public function testSaveReportsAnEmailThatIsInUse(): void
    {
        $this->expectFailedFlush($this->uniqueViolation());

        $this->expectException(CustomerEmailAlreadyUsedException::class);
        $this->expectExceptionMessage('Another customer already uses this email address.');

        $this->repository->save($this->customer());
    }

    public function testSaveReportsATypeOrStatusThatIsGone(): void
    {
        $this->expectFailedFlush($this->foreignKeyViolation());

        $this->expectException(CustomerReferenceNotFoundException::class);
        $this->expectExceptionMessage('The type or status of the customer no longer exists.');

        $this->repository->save($this->customer());
    }

    public function testSaveKeepsAnotherConstraintViolation(): void
    {
        $this->expectFailedFlush($this->notNullViolation());

        $this->expectException(NotNullConstraintViolationException::class);

        $this->repository->save($this->customer());
    }

    public function testStreamsOnePageAfterTheOther(): void
    {
        $firstPage = array_map($this->customer(...), array_fill(0, self::BATCH_SIZE, self::ULID));
        $lastPage = [$this->customer('01JKX8XGHVDZ46MWYMZT94YER5')];
        $queryBuilders = $this->expectPages($firstPage, $lastPage);
        $this->entityManager->method('contains')->willReturn(true);
        $this->entityManager->expects($this->exactly(self::BATCH_SIZE + 1))->method('detach');

        $customers = iterator_to_array($this->repository->findAllIterable(), false);

        $this->assertSame([...$firstPage, ...$lastPage], $customers);
        $this->assertPageQuery($queryBuilders[0], '', []);
        $this->assertPageQuery(
            $queryBuilders[1],
            ' WHERE customer.ulid > :lastUlid',
            [['lastUlid', self::ULID, UlidDbalType::NAME]]
        );
    }

    public function testStreamsAFreshCustomerAfterTheEntityManagerWasReplaced(): void
    {
        $fresh = $this->customer();
        $this->expectPages([$this->customer(), $this->customer()]);
        $this->entityManager->method('contains')->willReturn(false);
        $this->entityManager->expects($this->exactly(2))
            ->method('find')
            ->willReturnOnConsecutiveCalls($fresh, null);

        $this->assertSame(
            [$fresh],
            iterator_to_array($this->repository->findAllIterable(), false)
        );
    }

    /**
     * @param list<Customer> $pages
     *
     * @return list<QueryBuilder>
     */
    private function expectPages(array ...$pages): array
    {
        $queryBuilders = array_map(
            fn (): QueryBuilder => new QueryBuilder($this->entityManager),
            $pages
        );
        $queries = array_map(function (array $page): Query {
            $query = $this->createMock(Query::class);
            $query->method('setParameters')->willReturnSelf();
            $query->method('setFirstResult')->willReturnSelf();
            $query->expects($this->once())
                ->method('setMaxResults')
                ->with(self::BATCH_SIZE)
                ->willReturnSelf();
            $query->method('getResult')->willReturn($page);

            return $query;
        }, $pages);
        $this->entityManager->expects($this->exactly(count($pages)))
            ->method('createQueryBuilder')
            ->willReturnOnConsecutiveCalls(...$queryBuilders);
        $this->entityManager->method('createQuery')->willReturnOnConsecutiveCalls(...$queries);

        return $queryBuilders;
    }

    /**
     * @param list<array{string, string, string}> $parameters
     */
    private function assertPageQuery(
        QueryBuilder $queryBuilder,
        string $condition,
        array $parameters
    ): void {
        $this->assertSame(
            sprintf(
                'SELECT customer FROM %s customer%s ORDER BY customer.ulid ASC',
                Customer::class,
                $condition
            ),
            $queryBuilder->getDQL()
        );
        $this->assertSame($parameters, array_map(
            static fn (Query\Parameter $parameter): array => [
                $parameter->getName(),
                $parameter->getValue(),
                $parameter->getType(),
            ],
            $queryBuilder->getParameters()->toArray()
        ));
    }

    private function expectFind(
        ?Customer $customer,
        LockMode $lockMode = LockMode::NONE,
        ?int $lockVersion = null
    ): void {
        $this->entityManager->expects($this->once())
            ->method('find')
            ->with(
                Customer::class,
                ['tenantId' => (new TestTenant())->id(), 'ulid' => new Ulid(self::ULID)],
                $lockMode,
                $lockVersion
            )
            ->willReturn($customer);
    }

    private function customer(string $ulid = self::ULID): Customer
    {
        $customer = $this->createMock(Customer::class);
        $customer->method('getUlid')->willReturn($ulid);

        return $customer;
    }
}
