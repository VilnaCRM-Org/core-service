---
name: query-performance-analysis
description: Detect N+1 queries, analyze slow queries with EXPLAIN, identify missing indexes, and ensure safe online index migrations. Use when optimizing query performance, preventing performance regressions, or debugging slow endpoints. Complements database-migrations skill which covers index creation syntax.
---

# Query Performance Analysis & Index Management

## Context (Input)

Use this skill when:

- New or modified endpoints are slow
- Profiler shows many database queries for single operation
- Need to detect N+1 query problems
- Query execution time is high
- Slow statements in the PostgreSQL log
- Performance regression after code changes
- Planning safe index migrations for production
- Need to verify index effectiveness

## Task (Function)

Analyze query performance, detect N+1 issues, identify missing indexes, and create safe online index migrations with verification steps.

**Success Criteria**:

- N+1 queries detected and fixed
- Slow queries identified with EXPLAIN analysis
- Missing indexes detected and added
- Query performance meets acceptable thresholds (<100ms for reads, <500ms for writes)
- Index migrations are safe for production (no downtime)
- Performance regression tests added

---

## TL;DR - Quick Performance Checklist

**Before Merging Code:**

- [ ] Run endpoint with profiler - check query count
- [ ] No N+1 queries (queries in loops)
- [ ] Slow queries (<100ms) analyzed with EXPLAIN
- [ ] Missing indexes identified and added
- [ ] Eager loading used where appropriate
- [ ] Query count reasonable for operation (<10 queries ideal)
- [ ] Performance test added to prevent regression

**When Adding Indexes:**

- [ ] Index covers actual query patterns
- [ ] Index starts with `tenant_id` and ends with `id`
- [ ] Index creation is safe for production
- [ ] Verification steps included
- [ ] Index usage confirmed with `EXPLAIN (ANALYZE, BUFFERS)`

---

## Quick Start: 5-Step Performance Analysis

### Step 1: Log Every Statement

```bash
# Connect to the PostgreSQL container
docker compose exec database psql --username=core --dbname=core
```

```sql
-- Log all statements with their duration (local only)
ALTER DATABASE core SET log_min_duration_statement = 0;
```

```bash
# The setting is for new connections, so restart the PHP worker
docker compose restart php
```

**Note**: The local database, the user and the password come from `DB_NAME`, `DB_USER` and `DB_PASSWORD` in `.env`.

### Step 2: Run Your Endpoint

```bash
# Test endpoint
curl -H "Authorization: Bearer $(make --silent dev-token)" http://localhost/api/customers
```

### Step 3: Analyze Query Patterns

```bash
# View recent statements
docker compose logs --since 1m database | grep "duration:"

# Find repeated statements (N+1 pattern)
docker compose logs --since 1m --no-log-prefix database \
  | grep -oE "(execute [^:]+|statement): .*" | sed "s/^[^:]*: //" \
  | sort | uniq -c | sort -rn | head
```

With `pg_stat_statements` you get the same as a table. See [reference/postgresql-profiling-guide.md](reference/postgresql-profiling-guide.md).

### Step 4: Check for Performance Issues

**N+1 Problem Symptoms**:

- Same query executed many times
- Query count grows with data size
- Queries inside `foreach` loops

**Slow Query Symptoms**:

- `duration` >100ms
- `Seq Scan` on a large table
- High `Rows Removed by Filter` compared with the returned rows

### Step 5: Reset the Logging (Important!)

```sql
-- After analysis, reset the setting to avoid overhead
ALTER DATABASE core RESET log_min_duration_statement;

-- Or log only slow statements (production)
ALTER DATABASE core SET log_min_duration_statement = 200;
```

---

## Common Performance Issues

### Issue 1: N+1 Queries

**Detection**: 100+ queries for 100 records

**Fix**: Use eager loading

```php
// ❌ BAD: N+1 problem
$customers = $repository->findAll();  // 1 query
foreach ($customers as $customer) {
    $orders = $orderRepository->findByCustomer($customer);  // N queries!
}

// ✅ GOOD: Eager loading of an association with a fetch join
$customers = $this->createQueryBuilder('customer')
    ->innerJoin('customer.type', 'type')
    ->addSelect('type')
    ->getQuery()
    ->getResult();
```

**See**: [examples/n-plus-one-detection.md](examples/n-plus-one-detection.md) for complete guide

---

### Issue 2: Slow Queries (No Index)

**Detection**: EXPLAIN shows `Seq Scan`, execution time >100ms

**Fix**: Add index. The example is the index on `lead_source`, which this repository already has

```sql
-- Check query performance
EXPLAIN (ANALYZE, BUFFERS)
SELECT * FROM customers
WHERE tenant_id = '0194fa8e-c23b-0000-0000-000000000000' AND lead_source = 'Google'
ORDER BY id DESC LIMIT 30;

-- If "Seq Scan" with many "Rows Removed by Filter" → add index
```

**Add index in XML mapping**:

```xml
<!-- config/doctrine/Customer.orm.xml -->
<indexes>
    <index name="idx_customers_lead_source" columns="tenant_id,lead_source,id" />
</indexes>
```

**Add the same index in a migration and apply it**:

```php
$this->addSql('CREATE INDEX idx_customers_lead_source ON customers (tenant_id, lead_source, id)');
```

```bash
make migrations-migrate
make migrations-diff-check
make shard-rules
```

**See**: [examples/slow-query-analysis.md](examples/slow-query-analysis.md) for EXPLAIN interpretation

---

### Issue 3: Missing Indexes on Filtered Fields

#### Cursor pagination + ULID index strategy (this repo)

This service uses **cursor pagination** on `ulid` via API Platform. Doctrine ORM maps `ulid` to the native `uuid` column `id`, and the tenant is part of the primary key:

```xml
<id name="tenantId" type="tenant_id" column="tenant_id"><generator strategy="NONE" /></id>
<id name="ulid" type="ulid" column="id"><generator strategy="NONE" /></id>
```

**Best practice** for cursor pagination with filters is a **multi-column index** that starts with `tenant_id`, has the filter column(s) in the middle and ends with the cursor column:

- `(tenant_id, phone, id)` (API Platform filter by `phone`, cursor by `ulid`)
- `(tenant_id, created_at, id)` (date filter + cursor)

In XML mappings, use the column names, not the property names:

```xml
<index name="idx_customers_phone" columns="tenant_id,phone,id" />
```

**Detection**: Queries filter/sort on fields without indexes

**Common patterns needing indexes**:

- WHERE clause columns: `status_id = ?`
- ORDER BY columns: `created_at DESC`
- Combined filters: `status_id = ? AND type_id = ?`

**See**: [reference/index-strategies.md](reference/index-strategies.md) for index selection guide

---

## Performance Thresholds

| Operation                  | Target | Max Acceptable |
| -------------------------- | ------ | -------------- |
| GET single                 | <50ms  | 100ms          |
| GET collection (100 items) | <200ms | 500ms          |
| POST/PATCH/PUT             | <100ms | 300ms          |
| Query count per endpoint   | <5     | 10             |

**See**: [reference/performance-thresholds.md](reference/performance-thresholds.md) for complete thresholds

---

## Safe Index Migrations

A normal `CREATE INDEX` blocks every write to the table until the index is ready. `CREATE INDEX CONCURRENTLY` lets reads and writes continue:

- It scans the table twice, so it takes longer
- It cannot run inside a transaction, so it needs a migration of its own with `isTransactional()` returning `false`
- **Note**: It waits for older transactions. If it fails, it leaves an invalid index that you must drop

**Recommendation**: Use a normal `CREATE INDEX` for a new or small table. Use `CREATE INDEX CONCURRENTLY` for a large table that is in use, and run it during low-traffic periods.

```php
public function isTransactional(): bool
{
    return false;
}

public function up(Schema $schema): void
{
    $this->addSql(
        'CREATE INDEX CONCURRENTLY idx_customers_lead_source ON customers (tenant_id, lead_source, id)'
    );
}
```

### Production Migration Strategy

1. **Add index to XML mapping and to a migration** with the same name
2. **Schedule during low traffic** (or maintenance window for large collections)
3. **Run the migration**: `make migrations-migrate`
4. **Verify index created and valid**: `\d customers` in `psql` shows no `INVALID`
5. **Verify index is used**: Run EXPLAIN on queries
6. **Measure performance improvement**

---

## Performance Testing

```php
final class CustomerEndpointTest extends ApiTestCase
{
    public function testNoN1Queries(): void
    {
        // Arrange: Create test data
        for ($i = 0; $i < 50; $i++) {
            $this->createCustomer();
        }

        // Act: Enable query counter
        $this->enableQueryCounter();
        $this->client->request('GET', '/api/customers');

        // Assert: Should have minimal queries
        $queryCount = $this->getQueryCount();
        $this->assertLessThan(10, $queryCount, 'N+1 query detected!');
    }

    public function testEndpointPerformance(): void
    {
        // Measure response time
        $start = microtime(true);
        $response = $this->client->request('GET', '/api/customers');
        $duration = (microtime(true) - $start) * 1000;

        // Assert: Should be fast
        $this->assertLessThan(200, $duration, "Too slow: {$duration}ms");
    }
}
```

---

## Quick Commands Reference

```bash
# Open psql
docker compose exec database psql --username=core --dbname=core
```

```sql
-- Log all statements of new connections
ALTER DATABASE core SET log_min_duration_statement = 0;

-- View slow statements (needs the pg_stat_statements extension)
SELECT calls, mean_exec_time, query FROM pg_stat_statements
WHERE mean_exec_time > 100 ORDER BY mean_exec_time DESC;

-- Check indexes
\d customers

-- EXPLAIN query
EXPLAIN (ANALYZE, BUFFERS) SELECT * FROM customers
WHERE tenant_id = '0194fa8e-c23b-0000-0000-000000000000' AND email = 'test@example.com';

-- IMPORTANT: Reset the logging after analysis
ALTER DATABASE core RESET log_min_duration_statement;
```

```bash
# Apply migrations (creates indexes), then compare them with the mapping
make migrations-migrate
make migrations-diff-check
```

---

## Workflow Integration

### When to Use This Skill

**Use after**:

- [api-platform-crud](../api-platform-crud/SKILL.md) - After creating endpoints
- [database-migrations](../database-migrations/SKILL.md) - After adding entities

**Use before**:

- [load-testing](../load-testing/SKILL.md) - Optimize before load testing
- [ci-workflow](../ci-workflow/SKILL.md) - Validate performance in CI

**Related skills**:

- [testing-workflow](../testing-workflow/SKILL.md) - Add performance tests
- [documentation-sync](../documentation-sync/SKILL.md) - Document performance changes

---

## Reference Documentation

### Examples (Detailed Scenarios)

- **[examples/README.md](examples/README.md)** - Examples index
- **[examples/n-plus-one-detection.md](examples/n-plus-one-detection.md)** - Complete N+1 detection and fix guide
- **[examples/slow-query-analysis.md](examples/slow-query-analysis.md)** - EXPLAIN analysis walkthrough

### Reference Guides

- **[reference/performance-thresholds.md](reference/performance-thresholds.md)** - Acceptable performance limits
- **[reference/postgresql-profiling-guide.md](reference/postgresql-profiling-guide.md)** - Statement log, `pg_stat_statements` and plans
- **[reference/index-strategies.md](reference/index-strategies.md)** - When to use which index type

---

## Comparison: This Skill vs database-migrations

| Aspect      | query-performance-analysis | database-migrations          |
| ----------- | -------------------------- | ---------------------------- |
| **Purpose** | **WHAT** indexes to add    | **HOW** to create indexes    |
| **Focus**   | Performance analysis       | Schema definition            |
| **Tools**   | EXPLAIN, statement log     | Doctrine ORM, migrations     |
| **When**    | Debugging slow queries     | Creating entities/migrations |
| **Output**  | Performance insights       | XML mapping and migration    |

**Workflow**: Use this skill to **identify** needed indexes, then use database-migrations for the **XML and migration syntax**.

---

## Troubleshooting

**Issue**: The log shows no statements

**Solution**: `ALTER DATABASE ... SET` works for new connections only. Restart the `php` container and run `SHOW log_min_duration_statement` in a new `psql` session

---

**Issue**: EXPLAIN shows Seq Scan but index exists

**Solution**:

1. Check the table size: PostgreSQL reads a small table faster without an index
2. Verify the index starts with `tenant_id` and the filtered column, and the query has the tenant condition
3. Check that the query uses the column itself, not a function such as `LOWER(email)`
4. Run `ANALYZE customers` when the table changed a lot
5. Look for an `INVALID` index in `\d customers`

---

**Issue**: Container name error: "service 'postgres' is not running" or "no such service"

**Solution**: Use `database` as the service name:

```bash
docker compose exec database psql --username=core --dbname=core  # ✅ Correct
docker compose exec postgres psql                                # ❌ Wrong - service doesn't exist
```

---

**Issue**: Database name unknown

**Solution**: Look at `DB_NAME` in `.env`, or list the databases and tables:

```bash
docker compose exec database psql --username=core --list
docker compose exec database psql --username=core --dbname=core --command='\dt'
```

The application database contains `customers`, `customer_types` and `customer_statuses`.

---

## External Resources

- **[Using EXPLAIN](https://www.postgresql.org/docs/current/using-explain.html)**
- **[pg_stat_statements](https://www.postgresql.org/docs/current/pgstatstatements.html)**
- **[PostgreSQL Indexes](https://www.postgresql.org/docs/current/indexes.html)**
- **[Doctrine ORM Performance](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/improving-performance.html)**

---

## Best Practices

### DO ✅

- Log all statements in development for every new feature
- Analyze queries before deploying to production
- Add performance tests to prevent regressions
- Use eager loading to prevent N+1 queries
- Create indexes for frequently filtered/sorted fields
- Reset the logging after analysis (avoid overhead)

### DON'T ❌

- Leave `log_min_duration_statement = 0` enabled in production
- Add indexes without analyzing query patterns
- Ignore N+1 warnings (they compound quickly)
- Skip EXPLAIN analysis before adding indexes
- Forget to verify index is actually used after creation
- Hardcode database names (use `DB_NAME` variable or identify from `psql --list` first)
- Assume index creation is non-blocking (a normal `CREATE INDEX` blocks writes)
- Run `EXPLAIN (ANALYZE)` on an `INSERT`, `UPDATE` or `DELETE` outside a transaction that you roll back: it executes the statement
