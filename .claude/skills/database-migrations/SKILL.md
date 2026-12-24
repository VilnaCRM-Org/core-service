---
name: database-migrations
description: Create, manage, and apply database migrations using Doctrine ORM for PostgreSQL. Use when modifying entities, adding fields, managing database schema changes, creating repositories, or troubleshooting database issues.
---

# Database Migrations Skill

## Context (Input)

- New entity needs database persistence
- Existing entity requires schema changes (add/modify/remove fields)
- PostgreSQL repository needs implementation
- Database schema validation fails
- Need to set up indexes for performance

## Task (Function)

Create entities with XML mapping and repositories following hexagonal architecture, PostgreSQL best practices and the shard-ready rules.

**Success Criteria**: `make setup-test-db` runs without errors, `make migrations-diff-check` and `make shard-rules` pass, all tests pass.

---

## Core Principles

### Domain-Driven Design

- **Entities**: Domain layer (`{Context}/Domain/Entity/`)
- **Repository Interfaces**: Domain layer (`{Context}/Domain/Repository/`)
- **Repository Implementations**: Infrastructure layer (`{Context}/Infrastructure/Repository/`)
- **XML Mappings**: Infrastructure concern (`config/doctrine/`)

**See**: [implementing-ddd-architecture](../implementing-ddd-architecture/SKILL.md) for DDD patterns.

### PostgreSQL with Doctrine ORM

- Use **XML mappings** for all entity metadata (not annotations/attributes)
- Define indexes in the XML mapping **and** in the migration
- Use the custom types `ulid` and `tenant_id` for identifiers; both are native `uuid` columns
- Change the schema only with a new class in `migrations/` that contains literal SQL
- Migrations only add (expand-only): there is no `down()`

### Shard-Ready Rules

- Every tenant table has `tenant_id` in its primary key, unique keys and foreign keys to other tenant tables
- `TenantFilter` is the only tenant filter; no query joins rows of different tenants
- Reference tables, such as `customer_types`, have no `tenant_id`
- Every new table is listed in `tests/Citus/tables.json`

**See**: [postgresql-specifics.md](postgresql-specifics.md#shard-ready-rules) and `docs/shard-ready-rules.md`.

---

## Quick Start

### Creating a New Entity

#### Step 1: Create Entity (Domain Layer)

```php
// src/Core/{Context}/Domain/Entity/{Entity}.php
namespace App\Core\{Context}\Domain\Entity;

class Order
{
    public function __construct(
        private TenantId $tenantId,
        private UlidInterface $ulid,
        private string $number,
        private \DateTimeImmutable $createdAt
    ) {}

    // Getters only - no setters (immutability)
}
```

#### Step 2: Create XML Mapping

```xml
<!-- config/doctrine/Order.orm.xml, inside <doctrine-mapping> -->
<entity name="App\Core\{Context}\Domain\Entity\Order" table="orders">
    <unique-constraints>
        <unique-constraint name="uniq_orders_number" columns="tenant_id,number" />
    </unique-constraints>

    <id name="tenantId" type="tenant_id" column="tenant_id"><generator strategy="NONE" /></id>
    <id name="ulid" type="ulid" column="id"><generator strategy="NONE" /></id>

    <field name="number" type="string" length="255">
        <options><option name="collation">C</option></options>
    </field>
    <field name="createdAt" type="datetimetz_immutable" column="created_at" />
</entity>
```

`config/packages/doctrine.yaml` maps the namespace `App\Core\Customer\Domain\Entity`. An entity in another namespace needs its own mapping entry there, with its own `dir` and `prefix`.

#### Step 3: Configure API Platform

```yaml
# config/api_platform/resources/order.yaml
App\Core\{Context}\Domain\Entity\Order:
  shortName: Order
  operations:
    ApiPlatform\Metadata\GetCollection: ~
    ApiPlatform\Metadata\Get: ~
    ApiPlatform\Metadata\Post: ~
```

#### Step 4: Write the Migration

```php
// migrations/Version{YYYYMMDDHHMMSS}.php
public function up(Schema $schema): void
{
    $this->addSql(<<<'SQL'
        CREATE TABLE orders (
            tenant_id UUID NOT NULL,
            id UUID NOT NULL,
            number VARCHAR(255) NOT NULL COLLATE "C",
            created_at TIMESTAMP(3) WITH TIME ZONE NOT NULL,
            PRIMARY KEY (tenant_id, id)
        )
        SQL);
    $this->addSql('CREATE UNIQUE INDEX uniq_orders_number ON orders (tenant_id, number)');
}
```

Write the SQL literally. `scripts/check_shard_rules.py` reads it, so do not use `createTable()` or a variable table name. Add `orders` to `distributed` in `tests/Citus/tables.json`.

#### Step 5: Apply and Check

```bash
make migrations-migrate
make migrations-diff-check
make shard-rules
make citus-guard
```

**See**: [entity-creation-guide.md](entity-creation-guide.md) for complete workflow.

---

### Modifying Existing Entities

1. **Update Entity Class** (add/modify fields)
2. **Update XML Mapping** (add field definitions)
3. **Write a Migration** in `migrations/` that only adds
4. **Clear Cache**: `make cache-clear`
5. **Apply and Check**: `make migrations-migrate`, `make migrations-diff-check`, `make shard-rules`

**See**: [entity-modification-guide.md](entity-modification-guide.md)

---

### Creating Repositories

#### Step 1: Define Interface (Domain)

```php
// Domain/Repository/CustomerRepositoryInterface.php
interface CustomerRepositoryInterface
{
    public function save(Customer $customer): void;
    public function findByEmail(string $email): ?CustomerInterface;
}
```

#### Step 2: Implement (Infrastructure)

```php
// Infrastructure/Repository/OrmCustomerRepository.php
final class OrmCustomerRepository extends BaseRepository implements CustomerStreamRepositoryInterface
{
    // BaseRepository extends ServiceEntityRepository and gives find(), save() and delete()

    public function findByEmail(string $email): ?Customer
    {
        return $this->findOneByCriteria(['email' => strtolower($email)]);
    }

    protected function identifier(Ulid $ulid): array
    {
        return ['tenantId' => $this->tenantIdResolver->resolve(), 'ulid' => $ulid];
    }
}
```

**Step 3: Register in `services.yaml`**

```yaml
App\Core\Customer\Domain\Repository\CustomerStreamRepositoryInterface:
  alias: App\Core\Customer\Infrastructure\Repository\OrmCustomerRepository
```

**See**: [repository-patterns.md](repository-patterns.md)

---

## PostgreSQL-Specific Features

### Custom Types

| Type                   | Usage                | Purpose                                      |
| ---------------------- | -------------------- | -------------------------------------------- |
| `ulid`                 | `id` column (`uuid`) | Sortable, time-ordered identifiers           |
| `tenant_id`            | `tenant_id` column   | Tenant that owns the row, first in every key |
| `datetimetz_immutable` | Timestamps           | `TIMESTAMP(3) WITH TIME ZONE`, read as UTC   |

```xml
<id name="ulid" type="ulid" column="id"><generator strategy="NONE" /></id>
```

### Indexes

```xml
<!-- Filter indexes: tenant_id first, id last -->
<indexes>
    <index name="idx_customers_created_at" columns="tenant_id,created_at,id" />
    <index name="idx_customers_status" columns="tenant_id,status_id,id" />
</indexes>

<!-- Unique key: contains tenant_id -->
<unique-constraints>
    <unique-constraint name="uniq_customers_email" columns="tenant_id,email" />
</unique-constraints>
```

A large live table gets its index with `CREATE INDEX CONCURRENTLY`, in a migration of its own with `isTransactional()` returning `false`.

### Embeddables

For Value Objects:

```xml
<embedded name="address" class="App\Core\Customer\Domain\ValueObject\Address" />
```

**See**: [postgresql-specifics.md](postgresql-specifics.md)

---

## Available Commands

```bash
# Schema Management
make migrations-migrate                 # Apply pending migrations
make migrations-diff-check              # Fail when migrations and mapping differ (recreates the test database)
make setup-test-db                      # Drop and recreate test database (locally the same database as dev)
make reset-db                           # Drop and recreate the database of the current environment

# Shard-Ready Rules
make shard-rules                        # Check the mapping, the migrations and src/
make citus-guard                        # Prove that the schema can be distributed by tenant
make integration-tests-pooler           # Run the integration tests through PgBouncer

# Doctrine Console
docker compose exec php bin/console doctrine:migrations:generate   # Create an empty migration file
docker compose exec php bin/console doctrine:migrations:status     # Show applied and pending migrations
```

---

## Constraints (Parameters)

### NEVER

- Use Doctrine annotations/attributes in Domain entities
- Modify existing migrations after they're applied
- Drop or rename a column that a running version still uses
- Use `createTable()` or an interpolated table name in a migration
- Use sequences, `SERIAL` or `IDENTITY`
- Use raw SQL or `getConnection()` in `src/` (`make shard-rules` rejects it)
- Rely on session state, advisory locks or `LISTEN`: production uses PgBouncer in transaction mode
- Skip XML mapping validation
- Leave empty migration files in codebase
- Commit without testing schema changes
- Skip `make setup-test-db` before integration tests

### ALWAYS

- Create XML mappings for all entity metadata
- Keep Domain entities framework-agnostic
- Define indexes for frequently queried fields
- Put `tenant_id` in every key of a tenant table and list new tables in `tests/Citus/tables.json`
- Test migrations on dev database before committing
- Run `make setup-test-db` to verify schema
- Use Faker for unique test data (emails, names, etc.)
- Register resource directories in `api_platform.yaml`

---

## Format (Output)

### Expected Schema Validation Output

```bash
$ make migrations-diff-check
[OK] The mapping files are correct.
[OK] The database schema is in sync with the mapping files.
```

### Expected Test DB Setup Output

```bash
$ make setup-test-db
[OK] Database schema dropped successfully!
[OK] Successfully migrated to version: DoctrineMigrations\Version20261223000000
```

---

## Verification Checklist

After entity/migration changes:

- [ ] Entity defined in Domain layer (no framework imports)
- [ ] XML mapping created in `config/doctrine/`
- [ ] API Platform resource configured (if needed)
- [ ] Repository interface in Domain layer
- [ ] Repository implementation in Infrastructure layer
- [ ] Repository registered in `services.yaml`
- [ ] Migration added in `migrations/` with literal SQL, and applied with `make migrations-migrate`
- [ ] New table listed in `tests/Citus/tables.json`
- [ ] Mapping and migrations agree: `make migrations-diff-check`
- [ ] Shard-ready rules hold: `make shard-rules` and `make citus-guard`
- [ ] Test database setup works: `make setup-test-db`
- [ ] All integration tests pass
- [ ] `make deptrac` passes (no violations)
- [ ] `make ci` passes

---

## Related Skills

- [implementing-ddd-architecture](../implementing-ddd-architecture/SKILL.md) - DDD patterns and repository interfaces
- [api-platform-crud](../api-platform-crud/SKILL.md) - Configuring API Platform resources
- [deptrac-fixer](../deptrac-fixer/SKILL.md) - Fixing architectural violations

---

## Quick Commands

```bash
# Apply migrations
make migrations-migrate

# Compare migrations and mapping
make migrations-diff-check

# Check the shard-ready rules
make shard-rules

# Setup test database
make setup-test-db

# Clear cache after config changes
make cache-clear
```

---

## Reference Documentation

Detailed guides and examples:

- **[entity-creation-guide.md](entity-creation-guide.md)** - Complete entity creation workflow
- **[entity-modification-guide.md](entity-modification-guide.md)** - Modifying existing entities
- **[repository-patterns.md](repository-patterns.md)** - Repository implementation patterns
- **[postgresql-specifics.md](postgresql-specifics.md)** - PostgreSQL features, shard-ready rules and patterns
- **[reference/troubleshooting.md](reference/troubleshooting.md)** - Common issues and solutions
- **[examples/](examples/)** - Complete working examples

---

## Migration Best Practices

### 1. Clean Up Empty Migrations

**MANDATORY**: Delete empty migrations immediately.

```php
// ❌ DELETE: No actual changes
public function up(Schema $schema): void { }
```

### 2. Test Before Committing

1. Apply migration on dev database
2. Verify schema: `make migrations-diff-check`
3. Verify the shard-ready rules: `make shard-rules` and `make citus-guard`
4. Run all tests

### 3. Production Safety

Migrations only add. The old and the new version of the application run at the same time during a deployment, so leave an old column in place when the code stops using it.

```bash
# Always backup before migration
# Apply migration
make migrations-migrate
# Verify application works
# Keep backup for a restore: migrations have no down()
```

---

## Testing with Database

### Setup Test Database

```bash
make setup-test-db  # Before integration/E2E tests
```

### Integration Test Pattern

```php
final class CustomerRepositoryTest extends KernelTestCase
{
    private CustomerRepositoryInterface $repository;

    protected function setUp(): void
    {
        parent::setUp();
        (new PersistencePurger())->purge(self::getContainer());
        $this->repository = self::getContainer()->get(CustomerRepositoryInterface::class);
    }

    public function testSaveAndRetrieveCustomer(): void
    {
        $customer = $this->createCustomer(/* unique test data with Faker */);
        $this->repository->save($customer);

        $retrieved = $this->repository->findFresh($customer->getUlid());
        $this->assertNotNull($retrieved);
    }
}
```

**Important**: Always use Faker for unique test data.

---

## Troubleshooting

### Common Issues

**Database Connection Errors**:

```bash
docker compose ps database
docker compose logs database
```

**Schema Sync Issues**:

```bash
make migrations-diff-check
docker compose exec php bin/console doctrine:schema:update --dump-sql   # Shows the difference only
```

**Migration Conflicts**:

```bash
docker compose exec php bin/console doctrine:migrations:status
make reset-db   # Local only: rebuild from all migrations
```

**See**: [reference/troubleshooting.md](reference/troubleshooting.md) for comprehensive guide.
