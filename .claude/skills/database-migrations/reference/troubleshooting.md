# Database Migrations Troubleshooting

## Common Issues and Solutions

### Schema Validation Issues

#### Issue: Schema Not Valid

**Symptoms**:

```
[ERROR] The database schema is not in sync with the current mapping file.
```

**Diagnosis**:

```bash
make migrations-diff-check

# Show the SQL that is missing in the migrations
docker compose exec -e APP_ENV=test php bin/console doctrine:schema:update --dump-sql
```

**Common Causes**:

**1. Change in Only One Place**: a field or an index is in the XML mapping but not in a migration, or the other way round. Names, columns, lengths, collations and `NOT NULL` must match.

```xml
<!-- Mapping -->
<field name="leadSource" type="string" column="lead_source" length="255">
    <options><option name="collation">C</option></options>
</field>
```

```sql
-- Migration
lead_source VARCHAR(255) NOT NULL COLLATE "C"
```

**2. Namespace Mismatch**:

```xml
<!-- ❌ Wrong namespace -->
<entity name="App\Customer\Domain\Entity\Customer" table="customers">

<!-- ✅ Correct namespace -->
<entity name="App\Core\Customer\Domain\Entity\Customer" table="customers">
```

**3. Missing Field in Entity**:

```xml
<!-- XML has field that doesn't exist in entity -->
<field name="nonExistentField" type="string" />
```

**Solution**: Ensure the XML mapping matches the entity class and the migrations exactly. Fix it with a new migration, not with `doctrine:schema:update --force`.

#### Issue: Mapping File Not Found

**Symptoms**:

```
No mapping file found for class 'App\Core\Customer\Domain\Entity\Customer'
```

**Diagnosis**:

Check `config/packages/doctrine.yaml`:

```yaml
doctrine:
  orm:
    mappings:
      App:
        is_bundle: false
        type: xml
        dir: '%kernel.project_dir%/config/doctrine'
        prefix: 'App\Core\Customer\Domain\Entity'
        alias: App
```

**Solutions**:

1. **Verify file location**:

   ```bash
   ls -la config/doctrine/Customer.orm.xml
   ```

2. **Check file naming**: Must be `{Entity}.orm.xml`, and the class must be in the namespace of `prefix`. Another namespace needs its own mapping entry

3. **Clear cache**:
   ```bash
   make cache-clear
   ```

### Shard Rule Issues

#### Issue: `make shard-rules` Fails

**Symptoms**:

```
config/doctrine/Order.orm.xml: orders: the unique key (number) needs tenant_id
```

**Common Causes**:

| Message                                     | Fix                                                                    |
| ------------------------------------------- | ---------------------------------------------------------------------- |
| `is not in tests/Citus/tables.json`         | List the table as `distributed` or `reference`                         |
| `the unique key (...) needs tenant_id`      | Put `tenant_id` first in the key, in the mapping and in the migration  |
| `write CREATE TABLE as SQL`                 | Replace `createTable()` with literal SQL                               |
| `uses a sequence id; use a ULID`            | Use a `UUID` column and the `ulid` type with generator strategy `NONE` |
| `uses the database connection directly`     | Use a repository method with a query builder                           |
| `joins a tenant entity without a condition` | Add a condition on `tenantId` to the join                              |

#### Issue: Query Fails Without a Tenant

**Symptoms**: Doctrine throws because the parameter `tenant_id` of the filter `tenant` is not set.

**Cause**: The code ran outside a tenant. This is on purpose: a query must never read the rows of every tenant.

**Solution**: Let `TenantIdResolverInterface` resolve the tenant. With `CORE_TENANCY_MODE=single` it is `CORE_DEFAULT_TENANT_ID`. Do not disable the filter.

### Connection Issues

#### Issue: Connection Refused

**Symptoms**:

```
SQLSTATE[08006] [7] connection to server at "database", port 5432 failed: Connection refused
```

**Diagnosis**:

```bash
# Check PostgreSQL container
docker compose ps database

# Check PostgreSQL logs
docker compose logs database

# Check connection string
docker compose exec php printenv DATABASE_URL
```

**Solutions**:

**1. Container Not Running**:

```bash
docker compose up -d --wait database
```

**2. Wrong Connection String**:

Check `.env`:

```
DATABASE_URL=postgresql://${DB_USER}:${DB_PASSWORD}@database:5432/${DB_NAME}?serverVersion=${DB_VERSION}&charset=utf8
```

**3. Port Conflict**:

```bash
# Check if port 5432 is in use on the host
lsof -i :5432

# If conflict, change DB_PORT in .env
```

**4. Network Issues**:

```bash
# Recreate containers
make down
make start
```

#### Issue: Authentication Failed

**Symptoms**:

```
FATAL: password authentication failed for user "core"
```

**Solutions**:

**1. Check Credentials**:

`DB_USER`, `DB_PASSWORD` and `DB_NAME` in `.env` are used by the application and by the container.

**2. Reset PostgreSQL** (local only, deletes all data):

The image sets the password only when it creates the data directory. After a changed password, remove the volume:

```bash
docker compose down -v
docker compose up -d --wait database
make reset-db
```

#### Issue: Works Locally, Fails Behind PgBouncer

**Symptoms**: A setting, a temporary table or an advisory lock is gone in the next query.

**Cause**: Production uses PgBouncer in transaction mode. Two transactions can use two server connections.

**Solution**: Do not use session state, advisory locks or `LISTEN`. Test with `make integration-tests-pooler`.

### Index Issues

#### Issue: Duplicate Key Error

**Symptoms**:

```
SQLSTATE[23505]: Unique violation: duplicate key value violates unique constraint "uniq_customers_email"
```

**Cause**: Unique index violated

**Solutions**:

**1. Find Duplicates** (before you add a unique index):

```sql
SELECT tenant_id, phone, COUNT(*)
FROM customers
GROUP BY tenant_id, phone
HAVING COUNT(*) > 1;
```

**2. Remove Duplicates**:

```sql
-- Keep the oldest row, remove the rest
DELETE FROM customers newer
USING customers older
WHERE newer.tenant_id = older.tenant_id
  AND newer.phone = older.phone
  AND newer.id > older.id;
```

**3. Update Application Code**:

A validator such as `UniqueEmail` gives a good message, but two requests at the same time can both pass it. So also translate the database error in the repository:

```php
protected function constraintException(ConstraintViolationException $exception): Throwable
{
    return $exception instanceof UniqueConstraintViolationException
        ? new CustomerEmailAlreadyUsedException()
        : $exception;
}
```

#### Issue: Index Creation Failed

**Symptoms**:

```
CREATE INDEX CONCURRENTLY cannot run inside a transaction block
```

**Solutions**:

**1. Run the Migration Without a Transaction**:

Put the index in a migration of its own and return `false` from `isTransactional()`. See [Large Live Tables](../postgresql-specifics.md#large-live-tables).

**2. Drop an Invalid Index**:

A failed `CONCURRENTLY` build leaves an invalid index behind:

```sql
SELECT indexrelid::regclass FROM pg_index WHERE NOT indisvalid;
DROP INDEX CONCURRENTLY idx_customers_status_created;
```

**3. Run the Migration Again**:

```bash
make migrations-migrate
```

### Migration Issues

#### Issue: Migration Already Applied

**Symptoms**:

```
Migration VERSION already executed
```

**Solutions**:

**1. Check Migration Status**:

```bash
docker compose exec php bin/console doctrine:migrations:status
```

**2. Skip Migration**:

```bash
docker compose exec php bin/console doctrine:migrations:version 'DoctrineMigrations\VERSION' --add
```

**3. Rebuild the Local Database**:

Migrations have no `down()`, so there is no rollback. Locally, start again from an empty schema:

```bash
make reset-db
```

#### Issue: Migration Failed Midway

**Symptoms**:

```
Migration VERSION failed
```

**Solutions**:

**1. Check Migration Table**:

```sql
SELECT version, executed_at FROM doctrine_migration_versions ORDER BY version;
```

**2. Fix and Run Again**:

Each migration runs in its own transaction, so a failed one leaves no trace. Fix the SQL and run it again:

```bash
make migrations-migrate
```

A migration with `isTransactional()` returning `false` can stop halfway. Check what it did before you run it again.

**3. Database Backup and Restore**:

```bash
# Restore from backup if available
pg_restore --clean --if-exists --dbname="$BACKUP_TARGET_URL" /path/to/backup.dump
```

### Entity Hydration Issues

#### Issue: Class Not Found

**Symptoms**:

```
Class "App\Core\Customer\Domain\Entity\Customer" not found
```

**Solutions**:

**1. Clear Cache**:

```bash
make cache-clear
```

**2. Check Autoloader**:

```bash
composer dump-autoload
```

**3. Verify Namespace**:

Ensure entity namespace matches file location:

```
src/Core/Customer/Domain/Entity/Customer.php
→ App\Core\Customer\Domain\Entity\Customer
```

#### Issue: Property Not Accessible

**Symptoms**:

```
Property "email" in class "Customer" is not accessible
```

**Causes**:

**1. Missing Getter**:

```php
// ❌ No getter method
private string $email;

// ✅ Add getter
public function getEmail(): string
{
    return $this->email;
}
```

**2. Wrong Property Name in XML**:

```xml
<!-- ❌ Wrong property name -->
<field name="customerEmail" type="string" column="email" length="255" />

<!-- ✅ Match entity property -->
<field name="email" type="string" length="255" />
```

### Performance Issues

#### Issue: Slow Queries

**Symptoms**:

- API endpoints taking >1 second
- Database CPU high

**Diagnosis**:

Log slow statements (new connections only, so restart the `php` container after it):

```bash
docker compose exec database psql --username=core --dbname=core \
  --command="ALTER DATABASE core SET log_min_duration_statement = 100"
docker compose restart php
docker compose logs --follow database
```

**Solutions**:

**1. Add Indexes**:

Run the slow statement with `EXPLAIN`:

```sql
EXPLAIN (ANALYZE, BUFFERS)
SELECT * FROM customers
WHERE tenant_id = '0194fa8e-c23b-0000-0000-000000000000' AND phone = '+380501234567'
ORDER BY id DESC LIMIT 30;
```

A `Seq Scan` on a large table with many `Rows Removed by Filter` needs an index. It starts with `tenant_id` and ends with `id`. See [query-performance-analysis](../../query-performance-analysis/SKILL.md).

**2. Optimize Queries**:

```php
// ❌ BAD: Load all, filter in PHP
$customers = $this->repository->findAll();
foreach ($customers as $customer) {
    if ($customer->isConfirmed()) {
        // ...
    }
}

// ✅ GOOD: Filter in database
$customers = $this->repository->findBy(['confirmed' => true]);
```

**3. Use Pagination**:

```php
// ❌ BAD: Load all rows
$customers = $this->repository->findAll();

// ✅ GOOD: Load one page, starting after the last ULID
public function findAfter(?string $lastUlid, int $limit): array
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

#### Issue: High Memory Usage

**Symptoms**:

```
Fatal error: Allowed memory size exhausted
```

**Solutions**:

**1. Use Batch Processing**:

```php
// ❌ BAD: Load all at once
$customers = $this->repository->findAll();
foreach ($customers as $customer) {
    // Process...
}

// ✅ GOOD: Batch process; findAfter() is shown above
$lastUlid = null;

do {
    $customers = $this->findAfter($lastUlid, 100);

    foreach ($customers as $customer) {
        // Process...
        $lastUlid = $customer->getUlid();
    }

    $this->getEntityManager()->clear();  // Free memory
} while ($customers !== []);
```

**2. Use the Stream Repository**:

```php
// CustomerStreamRepositoryInterface reads page by page and detaches each page
foreach ($this->customerStreamRepository->findAllIterable() as $customer) {
    // Process one at a time
}
```

Do not use `toIterable()` for this: the PostgreSQL driver loads the whole result into memory first.

### Test Database Issues

#### Issue: Test Data Persists

**Symptoms**:

- Tests fail due to existing data
- Duplicate key errors in tests

**Solutions**:

**1. Reset Test Database**:

```bash
make setup-test-db
```

**2. Empty the Tables in setUp**:

```php
protected function setUp(): void
{
    parent::setUp();

    (new PersistencePurger())->purge(self::getContainer());
}
```

`tests/Integration/PersistencePurger.php` uses the Doctrine `ORMPurger`. `BaseApiCase` and `PinningTestCase` already call it.

#### Issue: APP_ENV Not Set to 'test'

**Symptoms**:

- Tests modify production database
- Unable to connect to test database

**Solution**:

Ensure `APP_ENV=test` in test execution:

```bash
# In Makefile
unit-tests:
    docker compose exec -e APP_ENV=test php vendor/bin/phpunit --testsuite=Unit

integration-tests:
    docker compose exec -e APP_ENV=test php vendor/bin/phpunit --testsuite=Integration
```

Check `.env.test`:

```
APP_ENV=test
DATABASE_URL=postgresql://${DB_USER}:${DB_PASSWORD}@database:5432/${DB_NAME}?serverVersion=${DB_VERSION}&charset=utf8
```

### Docker Issues

#### Issue: Container Exits Immediately

**Symptoms**:

```
database exited with code 1
```

**Diagnosis**:

```bash
docker compose logs database
```

**Solutions**:

**1. Port Already in Use**:

```bash
# Find process using port
lsof -i :5432

# Stop that process or change DB_PORT in .env
```

**2. Volume Permission Issues**:

```bash
# Remove volumes
docker compose down -v

# Recreate
docker compose up -d --wait database
make reset-db
```

**3. Insufficient Resources**:

Check Docker resources (CPU, memory) and increase if needed.

## Debugging Tips

### Enable Query Logging

Let PostgreSQL log every statement of new connections:

```bash
docker compose exec database psql --username=core --dbname=core \
  --command="ALTER DATABASE core SET log_min_duration_statement = 0"
docker compose restart php
docker compose logs --follow database

# Afterwards
docker compose exec database psql --username=core --dbname=core \
  --command="ALTER DATABASE core RESET log_min_duration_statement"
```

### Use a Database GUI

Any PostgreSQL client works, for example pgAdmin or DBeaver:

1. Connect: `localhost:5432` (`DB_PORT`), database `core`, user `core`, password from `.env`
2. View tables, rows and indexes
3. Run queries with `EXPLAIN`

### Check Doctrine Cache

```bash
# Clear metadata cache
docker compose exec php bin/console doctrine:cache:clear-metadata
```

### Use Profiler in Development

In `.env`:

```
APP_ENV=dev
APP_DEBUG=true
```

Visit `https://localhost/api/customers` then check profiler toolbar for database queries.

### Manual Database Inspection

```bash
# Open the PostgreSQL shell
docker compose exec database psql --username=core --dbname=core
```

```sql
-- List tables
\dt

-- Show columns, indexes and foreign keys
\d customers

-- View rows
SELECT * FROM customers ORDER BY id DESC LIMIT 10;

-- Count rows
SELECT COUNT(*) FROM customers;
```

## Preventive Measures

### 1. Always Use Unique Test Data

```php
// ✅ GOOD
$customer = $this->createCustomer(
    ulid: (string) $this->faker->ulid(),
    email: $this->faker->unique()->email()  // unique()
);
```

### 2. Let the Database Guard the Rules

Use `NOT NULL`, unique keys and foreign keys in the migration. Translate the violation into a domain exception in `constraintException()`.

### 3. Use Transactions for Several Flushes

```php
$this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($customer, $type): void {
    $entityManager->persist($type);
    $entityManager->persist($customer);
});
```

### 4. Monitor Index Usage

```sql
-- Find unused indexes
SELECT relname, indexrelname, idx_scan
FROM pg_stat_user_indexes
WHERE idx_scan = 0
ORDER BY relname;
```

### 5. Regular Backups

```bash
# Backup production database
pg_dump --format=custom --file="/backups/core-$(date +%Y%m%d).dump" "$PRODUCTION_DATABASE_URL"
```

## Getting Help

If issues persist:

1. Check Doctrine ORM documentation: https://www.doctrine-project.org/projects/doctrine-orm/en/current/index.html
2. Check PostgreSQL documentation: https://www.postgresql.org/docs/current/
3. Review [`AGENTS.md`](../../../../AGENTS.md) for project-specific patterns and workflows
4. Check project GitHub issues
5. Review API Platform Doctrine documentation: https://api-platform.com/docs/core/doctrine-filters/
