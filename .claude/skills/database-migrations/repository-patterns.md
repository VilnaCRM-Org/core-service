# Repository Patterns

## Overview

Repositories implement the Repository Pattern as part of Hexagonal Architecture, providing abstraction between the domain layer and data persistence layer.

## Repository Structure

### Step 1: Define Repository Interface (Domain Layer)

**Location**: `src/{Context}/Domain/Repository/{Entity}RepositoryInterface.php`

```php
<?php

declare(strict_types=1);

namespace App\Core\Customer\Domain\Repository;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Entity\CustomerInterface;

interface CustomerRepositoryInterface
{
    /**
     * Persist customer to database
     */
    public function save(Customer $customer): void;

    /**
     * Find customer by unique email
     */
    public function findByEmail(string $email): ?CustomerInterface;

    /**
     * Find customer by ULID, possibly from the cache
     */
    public function find(mixed $id, int $lockMode = 0, ?int $lockVersion = null): ?object;

    /**
     * Find customer by ULID in the database, never from the cache
     */
    public function findFresh(mixed $id, int $lockMode = 0, ?int $lockVersion = null): ?object;

    /**
     * Remove customer from database
     */
    public function delete(Customer $customer): void;

    public function deleteByEmail(string $email): void;

    public function deleteById(mixed $id): void;
}
```

**Key Principles**:

- Interface in **Domain layer** (no infrastructure dependencies)
- Return domain entities, not arrays or DTOs
- Method names describe business operations
- Use type hints for IDE support and type safety

### Step 2: Implement Repository (Infrastructure Layer)

**Location**: `src/{Context}/Infrastructure/Repository/Orm{Entity}Repository.php`

```php
<?php

declare(strict_types=1);

namespace App\Core\Customer\Infrastructure\Repository;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Exception\CustomerEmailAlreadyUsedException;
use App\Core\Customer\Domain\Repository\CustomerStreamRepositoryInterface;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\Transformer\UlidTransformer;
use App\Shared\Infrastructure\Validator\UlidValidator;
use Doctrine\DBAL\Exception\ConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;
use Throwable;

/**
 * @extends BaseRepository<Customer>
 */
final class OrmCustomerRepository extends BaseRepository implements CustomerStreamRepositoryInterface
{
    public function __construct(
        ManagerRegistry $registry,
        UlidValidator $ulidValidator,
        UlidTransformer $ulidTransformer,
        private readonly TenantIdResolverInterface $tenantIdResolver
    ) {
        parent::__construct($registry, Customer::class, $ulidValidator, $ulidTransformer);
    }

    public function findByEmail(string $email): ?Customer
    {
        return $this->findOneByCriteria(['email' => strtolower($email)]);
    }

    // findAllIterable(), findFresh(), deleteByEmail() and deleteById() are left out here

    /**
     * The primary key of a tenant table: tenant and ULID
     *
     * @return array<string, object>
     */
    protected function identifier(Ulid $ulid): array
    {
        return [
            'tenantId' => $this->tenantIdResolver->resolve(),
            'ulid' => $ulid,
        ];
    }

    /**
     * Turns a database error into a domain exception
     */
    protected function constraintException(ConstraintViolationException $exception): Throwable
    {
        return $exception instanceof UniqueConstraintViolationException
            ? new CustomerEmailAlreadyUsedException()
            : $exception;
    }
}
```

`TenantFilter` adds `tenant_id = ...` to every query of a tenant table. Do not repeat this condition in a repository. A repository for a reference table, such as `OrmTypeRepository`, returns `['ulid' => $ulid]` from `identifier()`.

### Step 3: Register Repository

**In `config/services.yaml`**:

```yaml
services:
  # Base repository: persistence only
  App\Core\Customer\Infrastructure\Repository\OrmCustomerRepository:
    public: true

  # Cached repository: wraps the base repository
  App\Core\Customer\Infrastructure\Repository\CachedCustomerRepository:
    arguments:
      $inner: '@App\Core\Customer\Infrastructure\Repository\OrmCustomerRepository'
      $cache: '@cache.customer'

  # Alias interface to implementation
  App\Core\Customer\Domain\Repository\CustomerRepositoryInterface:
    alias: App\Core\Customer\Infrastructure\Repository\CachedCustomerRepository
    public: true
```

## Common Repository Methods

### Basic CRUD Operations

```php
interface CustomerRepositoryInterface
{
    // Create/Update
    public function save(Customer $customer): void;

    // Read
    public function find(mixed $id, int $lockMode = 0, ?int $lockVersion = null): ?object;

    // Delete
    public function delete(Customer $customer): void;
}
```

### Find Methods

```php
// Find by unique field
public function findByEmail(string $email): ?Customer;

// Find by non-unique field (returns array)
public function findByStatus(CustomerStatus $status): array;

// Find with criteria
public function findByMultipleCriteria(array $criteria): array;

// Find with pagination
public function findAfter(?string $lastUlid, int $limit): array;
```

### Existence Checks

```php
public function exists(string $id): bool
{
    return $this->find($id) !== null;
}

public function existsByEmail(string $email): bool
{
    return $this->count(['email' => strtolower($email)]) > 0;
}
```

### Count Methods

```php
// ServiceEntityRepository already gives count(array $criteria = [])

public function countByStatus(CustomerStatus $status): int
{
    return $this->count(['status' => $status]);
}
```

## Advanced Query Patterns

### Query Builder

```php
/** @return list<Customer> */
public function findConfirmedCreatedAfter(\DateTimeImmutable $date): array
{
    return $this->createQueryBuilder('customer')
        ->andWhere('customer.confirmed = true')
        ->andWhere('customer.createdAt >= :date')
        ->setParameter('date', $date, Types::DATETIMETZ_IMMUTABLE)
        ->orderBy('customer.createdAt', 'DESC')
        ->addOrderBy('customer.ulid', 'DESC')
        ->getQuery()
        ->getResult();
}
```

End every order with `ulid`. Otherwise rows with the same date can change places between pages.

### Complex Queries

```php
/** @return list<Customer> */
public function findByComplexCriteria(
    ?CustomerStatus $status = null,
    ?bool $confirmed = null,
    ?string $emailPrefix = null
): array {
    $queryBuilder = $this->createQueryBuilder('customer');

    if ($status !== null) {
        $queryBuilder
            ->andWhere('customer.status = :status')
            ->setParameter('status', (string) $status->getUlid(), UlidDbalType::NAME);
    }

    if ($confirmed !== null) {
        $queryBuilder->andWhere('customer.confirmed = :confirmed')->setParameter('confirmed', $confirmed);
    }

    if ($emailPrefix !== null) {
        $queryBuilder
            ->andWhere('customer.email LIKE :email')
            ->setParameter('email', addcslashes(strtolower($emailPrefix), '\\%_') . '%');
    }

    return $queryBuilder->orderBy('customer.ulid', 'DESC')->getQuery()->getResult();
}
```

Give a ULID parameter the type `UlidDbalType::NAME`. Without it Doctrine sends the 26-character text, and PostgreSQL refuses it for a `uuid` column.

### Joins

```php
// ✅ A join to a reference table needs no tenant condition
$this->createQueryBuilder('customer')
    ->innerJoin('customer.type', 'type')
    ->addSelect('type');
```

A join to another tenant entity needs a condition on `tenantId`. `make shard-rules` rejects a join without it. It also rejects raw SQL and `getConnection()` in `src/`.

### Pagination

Page by ULID instead of by offset. PostgreSQL then starts at the right place in the index and does not read the skipped rows:

```php
/** @return list<Customer> */
public function findAfter(?string $lastUlid, int $limit = 30): array
{
    $queryBuilder = $this->createQueryBuilder('customer')
        ->orderBy('customer.ulid', 'ASC')
        ->setMaxResults($limit);

    if ($lastUlid !== null) {
        $queryBuilder
            ->andWhere('customer.ulid > :lastUlid')
            ->setParameter('lastUlid', $lastUlid, UlidDbalType::NAME);
    }

    return $queryBuilder->getQuery()->getResult();
}
```

`OrmCustomerRepository::findAllIterable()` uses this pattern to stream all customers of a tenant.

## Transaction Handling

### Explicit Flush

```php
public function saveBatch(array $customers): void
{
    foreach ($customers as $customer) {
        $this->getEntityManager()->persist($customer);
    }

    // Single flush, so single transaction, for all entities
    $this->getEntityManager()->flush();
}
```

### Without Auto-Flush

```php
public function saveWithoutFlush(Customer $customer): void
{
    $this->getEntityManager()->persist($customer);
    // Caller must flush
}

public function flushAll(): void
{
    $this->getEntityManager()->flush();
}
```

### Constraint Errors

A failed flush closes the entity manager. `BaseRepository::save()` and `delete()` call `resetManager()` and throw the exception from `constraintException()`. A method that calls `flush()` itself must handle this too, so prefer `save()`.

## Repository Best Practices

### 1. Keep Methods Focused

```php
// ✅ GOOD: Specific, clear purpose
public function findByEmail(string $email): ?Customer;
public function findByStatus(CustomerStatus $status): array;

// ❌ BAD: Generic, unclear
public function find(array $params): array;
```

### 2. Return Domain Entities

```php
// ✅ GOOD: Return entity
public function findById(string $id): ?Customer;

// ❌ BAD: Return array
public function findById(string $id): ?array;
```

### 3. Use Type Hints

```php
// ✅ GOOD: Explicit types
public function save(Customer $customer): void;
public function findById(string $id): ?Customer;

// ❌ BAD: No type hints
public function save($customer);
public function findById($id);
```

### 4. Handle Not Found Gracefully

```php
// ✅ GOOD: Return null for optional find
public function findById(string $id): ?Customer
{
    return $this->find($id);
}

// ✅ GOOD: Throw exception for required find
public function getById(string $id): Customer
{
    return $this->find($id) ?? throw new CustomerNotFoundException($id);
}
```

### 5. Avoid Business Logic in Repository

```php
// ❌ BAD: Business logic in repository
public function activateCustomer(string $id): void
{
    $customer = $this->findById($id);
    $customer->setActive(true);
    $this->save($customer);
}

// ✅ GOOD: Repository only handles persistence
public function save(Customer $customer): void
{
    $this->getEntityManager()->persist($customer);
    $this->getEntityManager()->flush();
}

// Business logic in service/command handler
public function handle(ActivateCustomerCommand $command): void
{
    $customer = $this->repository->getById($command->customerId);
    $customer->activate();  // Business logic in entity
    $this->repository->save($customer);
}
```

## Testing Repositories

### Unit Tests (with Mocks)

```php
<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Infrastructure\Repository;

use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Domain\Exception\CustomerReferenceInUseException;
use App\Core\Customer\Infrastructure\Repository\OrmTypeRepository;
use App\Shared\Domain\ValueObject\Ulid;

final class OrmTypeRepositoryTest extends OrmRepositoryTestCase
{
    private OrmTypeRepository $repository;
    private CustomerType $type;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new OrmTypeRepository(
            $this->registry,
            $this->ulidValidator,
            $this->ulidTransformer
        );
        $this->type = new CustomerType('active', new Ulid('01JKX8XGHVDZ46MWYMZT94YER4'));
    }

    public function testSave(): void
    {
        $this->expectPersisted($this->type);

        $this->repository->save($this->type);
    }

    public function testDeleteReportsATypeThatIsInUse(): void
    {
        $this->expectFailedFlush($this->foreignKeyViolation());
        $this->expectException(CustomerReferenceInUseException::class);

        $this->repository->delete($this->type);
    }
}
```

`OrmRepositoryTestCase` mocks the `ManagerRegistry` and the `EntityManagerInterface`.

### Integration Tests (with Real Database)

Extend `PinningTestCase`. It empties the tables, clears the cache and saves one type and one status:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer\Infrastructure\Repository;

use App\Core\Customer\Domain\Entity\Customer;
use App\Tests\Integration\Customer\Infrastructure\PinningTestCase;

final class CustomerRepositoryIntegrationTest extends PinningTestCase
{
    public function testSaveAndRetrieveCustomer(): void
    {
        $customer = $this->givenCustomer(self::FIRST, 'first@example.com');
        $this->detachAll();

        $retrieved = $this->customers->findFresh(self::FIRST);

        self::assertInstanceOf(Customer::class, $retrieved);
        self::assertSame($customer->getInitials(), $retrieved->getInitials());
        self::assertSame($customer->getEmail(), $retrieved->getEmail());
    }

    public function testFindByEmailReturnsCustomer(): void
    {
        $this->givenCustomer(self::FIRST, 'first@example.com');
        $this->detachAll();

        self::assertSame(self::FIRST, $this->customers->findByEmail('FIRST@example.com')?->getUlid());
    }

    public function testDeleteCustomer(): void
    {
        $customer = $this->givenCustomer();

        $this->customers->delete($customer);

        self::assertNull($this->customers->findFresh(self::FIRST));
    }
}
```

`detachAll()` clears the entity manager, so the next read comes from PostgreSQL. A test for a tenant table should also prove that another tenant cannot read the row; see `tests/Integration/TenantIsolationTest.php`.

## Custom Repository Base Class

`src/Core/Customer/Infrastructure/Repository/BaseRepository.php` holds the shared functionality:

```php
/**
 * @template T of object
 *
 * @extends ServiceEntityRepository<T>
 */
abstract class BaseRepository extends ServiceEntityRepository
{
    // find():   an id that is not a ULID matches nothing
    // save():   persist and flush
    // delete(): remove and flush
    // findOneByCriteria(): find one entity by field values

    /** @return array<string, object> */
    abstract protected function identifier(Ulid $ulid): array;

    abstract protected function constraintException(ConstraintViolationException $exception): Throwable;
}
```

**Usage**:

```php
/**
 * @extends BaseRepository<CustomerType>
 */
final class OrmTypeRepository extends BaseRepository implements TypeRepositoryInterface
{
    public function __construct(
        ManagerRegistry $registry,
        UlidValidator $ulidValidator,
        UlidTransformer $ulidTransformer
    ) {
        parent::__construct($registry, CustomerType::class, $ulidValidator, $ulidTransformer);
    }

    protected function identifier(Ulid $ulid): array
    {
        return ['ulid' => $ulid]; // A reference table has no tenant
    }

    protected function constraintException(ConstraintViolationException $exception): Throwable
    {
        return $exception instanceof ForeignKeyConstraintViolationException
            ? new CustomerReferenceInUseException()
            : $exception;
    }
}
```

## Checklist

Before committing repository:

- [ ] Interface defined in Domain layer
- [ ] Implementation in Infrastructure layer
- [ ] Registered in `services.yaml`
- [ ] Methods return domain entities (not arrays)
- [ ] Type hints used for all parameters and return types
- [ ] No business logic in repository
- [ ] No raw SQL, no `getConnection()` and no hand-written tenant condition: `make shard-rules`
- [ ] Unit tests written
- [ ] Integration tests written
- [ ] Documentation updated

## Next Steps

After creating repository:

1. Write unit tests for repository interface
2. Write integration tests with real database
3. Document repository methods in `docs/developer-guide.md`
4. Use repository in command handlers and services
