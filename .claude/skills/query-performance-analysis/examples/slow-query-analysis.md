# Slow Query Analysis with EXPLAIN

## Scenario

A search for customers whose initials contain `john` takes 3 seconds to respond. Need to identify why it's slow and fix it.

## Problem Description

```php
/** @return list<Customer> */
public function searchCustomers(string $term): array
{
    return $this->createQueryBuilder('customer')
        ->andWhere('customer.initials LIKE :term')
        ->setParameter('term', '%' . addcslashes($term, '\\%_') . '%')
        ->orderBy('customer.ulid', 'DESC')
        ->setMaxResults(30)
        ->getQuery()
        ->getResult();
}
```

**Symptom**: Takes 3+ seconds for 50,000 customers

---

## Step 1: Log Slow Statements

```bash
docker compose exec database psql --username=core --dbname=core \
  --command="ALTER DATABASE core SET log_min_duration_statement = 100"
docker compose restart php
```

---

## Step 2: Execute Query

```bash
# Call the endpoint that uses searchCustomers()
curl -H "Authorization: Bearer $(make --silent dev-token)" "http://localhost/api/your-endpoint?term=john"
```

---

## Step 3: Find Slow Queries

```bash
# Statements slower than 100ms
docker compose logs --since 5m database | grep "duration:"
```

**Output** (shortened):

```text
LOG:  duration: 2847.113 ms  execute <unnamed>: SELECT c0_.initials AS initials_0, ...
      FROM customers c0_
      WHERE (c0_.initials LIKE $1) AND ((c0_.tenant_id = '0194fa8e-c23b-0000-0000-000000000000'))
      ORDER BY c0_.id DESC LIMIT 30
DETAIL:  Parameters: $1 = '%john%'
```

`TenantFilter` added the condition on `tenant_id`.

---

## Step 4: Run EXPLAIN

```sql
EXPLAIN (ANALYZE, BUFFERS)
SELECT * FROM customers
WHERE tenant_id = '0194fa8e-c23b-0000-0000-000000000000' AND initials LIKE '%john%'
ORDER BY id DESC LIMIT 30;
```

**Full Output** (example):

```text
Limit  (actual time=2846.801..2846.809 rows=12.00 loops=1)
  Buffers: shared hit=112 read=1138
  ->  Sort  (actual time=2846.799..2846.803 rows=12.00 loops=1)
        Sort Key: id DESC
        Sort Method: quicksort  Memory: 28kB
        ->  Seq Scan on customers  (actual time=3.114..2846.702 rows=12.00 loops=1)   🚨 Whole table!
              Filter: (((initials)::text ~~ '%john%'::text) AND (tenant_id = '0194fa8e-...'::uuid))
              Rows Removed by Filter: 49988                                           🚨 Read all rows!
              Buffers: shared hit=112 read=1138
Planning Time: 0.214 ms
Execution Time: 2847.021 ms                                                           🚨 2.8 seconds!
```

---

## Analysis

### Red Flags 🚨

1. **`Seq Scan`** - Reads the whole table (no index)
2. **`Rows Removed by Filter: 49988`** - Read every row and dropped almost all
3. **`Buffers: ... read=1138`** - Pages came from disk, not from the cache
4. **`Execution Time: 2847 ms`** - Very slow (2.8s)
5. **12 rows returned, 50,000 rows read** - Read 4,166 rows per result!

### Problem

A `LIKE` with a leading wildcard on `initials` cannot use a B-tree index → **full table scan**.

---

## Solution: Add the Right Index

### Option 1: Trigram Index (Best for "Contains" Search)

A GIN index on trigrams supports `LIKE '%term%'`. The `btree_gin` extension lets the same index start with `tenant_id`. The XML mapping cannot describe the operator class, so discuss with the reviewers how `make migrations-diff-check` treats this index.

```php
// A migration of its own; isTransactional() returns false
$this->addSql('CREATE EXTENSION IF NOT EXISTS pg_trgm');
$this->addSql('CREATE EXTENSION IF NOT EXISTS btree_gin');
$this->addSql(
    'CREATE INDEX CONCURRENTLY idx_customers_initials_trgm ON customers USING gin (tenant_id, initials gin_trgm_ops)'
);
```

**Apply the migration**:

```bash
make migrations-migrate
make migrations-diff-check
make shard-rules
```

The query stays the same. A term with fewer than three characters cannot use the index well.

---

### Option 2: B-tree Index with Prefix Match

```xml
<!-- config/doctrine/Customer.orm.xml; this index already exists -->
<index name="idx_customers_initials" columns="tenant_id,initials,id" />
```

**Update query**:

```php
/** @return list<Customer> */
public function searchCustomers(string $term): array
{
    // Use prefix match (can use index)
    return $this->createQueryBuilder('customer')
        ->andWhere('customer.initials LIKE :term')
        ->setParameter('term', addcslashes($term, '\\%_') . '%')
        ->orderBy('customer.ulid', 'DESC')
        ->setMaxResults(30)
        ->getQuery()
        ->getResult();
}
```

**Note**: A prefix `LIKE` (`term%`) can use the B-tree index, because the column has the collation `C`. `LIKE '%term%'` and `ILIKE` cannot!

---

## Verification

### Step 1: Run EXPLAIN Again

```sql
EXPLAIN (ANALYZE, BUFFERS)
SELECT * FROM customers
WHERE tenant_id = '0194fa8e-c23b-0000-0000-000000000000' AND initials LIKE '%john%'
ORDER BY id DESC LIMIT 30;
```

**Output After Fix** (example):

```text
Limit  (actual time=14.702..14.708 rows=12.00 loops=1)
  ->  Sort  (actual time=14.700..14.703 rows=12.00 loops=1)
        Sort Key: id DESC
        ->  Bitmap Heap Scan on customers  (actual time=14.611..14.682 rows=12.00 loops=1)
              Recheck Cond: ((tenant_id = '0194fa8e-...'::uuid) AND ((initials)::text ~~ '%john%'::text))
              Heap Blocks: exact=12
              ->  Bitmap Index Scan on idx_customers_initials_trgm   ✅ Using the index!
                    (actual time=14.590..14.591 rows=12.00 loops=1)
Execution Time: 15.012 ms                                           ✅ 15ms (was 2847ms!)
```

### Improvement

- **Before**: 2847ms, read 50,000 rows
- **After**: 15ms, read 12 rows
- **Result**: **189x faster!** ✅

---

## EXPLAIN Key Metrics Reference

| Field                       | Good Value                                           | Bad Value                   | Meaning                   |
| --------------------------- | ---------------------------------------------------- | --------------------------- | ------------------------- |
| Scan node                   | `Index Scan`, `Index Only Scan`, `Bitmap Index Scan` | `Seq Scan` on a large table | Execution method          |
| `Execution Time`            | <100ms                                               | >500ms                      | Total query time          |
| `Rows Removed by Filter`    | Low number                                           | >> rows                     | Rows read and dropped     |
| `Buffers`                   | Mostly `hit`                                         | Many `read`                 | Pages from cache or disk  |
| `rows` (estimate vs actual) | Close                                                | Far apart                   | Quality of the statistics |
| `Sort Method`               | `quicksort`                                          | `external merge  Disk`      | Sort in memory or on disk |

---

## Common Slow Query Patterns

Every query also has the condition on `tenant_id`; the examples leave it out. They show what happens without the index: `config/doctrine/Customer.orm.xml` already has the indexes for `lead_source`, `created_at` and `updated_at`.

### Pattern 1: No Index (Seq Scan)

```sql
-- Slow
SELECT * FROM customers WHERE lead_source = 'Google';

-- Seq Scan, Rows Removed by Filter: 49000
```

**Fix**: Add an index on `(tenant_id, lead_source, id)`

---

### Pattern 2: Non-Selective Index

```sql
-- Has index but not selective: 49,000 of 50,000 are confirmed!
SELECT * FROM customers WHERE confirmed = true;

-- Seq Scan: PostgreSQL ignores the index, because reading the table is cheaper
```

**Fix**: Add a multi-column or partial index, page the result, or refine the query

---

### Pattern 3: Wrong Index Order (Multi-Column Index)

```xml
<!-- Index: status + created_at -->
<index name="idx_customers_status_created" columns="tenant_id,status_id,created_at,id" />
```

```sql
-- This can't use the index efficiently!
SELECT * FROM customers WHERE created_at > '2026-01-01';

-- Skips status_id. PostgreSQL 18+ can skip-scan it, but only few status values make this cheap
```

**Fix**: Create a separate index on `(tenant_id, created_at, id)` or reorder the index

---

### Pattern 4: LIKE Without Prefix

```sql
-- Can't use a B-tree index
SELECT * FROM customers WHERE initials LIKE '%john%';

-- Seq Scan
```

**Fix**: Use a trigram index or a prefix (`LIKE 'john%'`)

---

### Pattern 5: Sort Without Index

```sql
-- Sort column not indexed
SELECT * FROM customers ORDER BY updated_at DESC LIMIT 30;

-- Seq Scan + Sort
```

**Fix**: Add an index on `(tenant_id, updated_at, id)`. It works for both sort directions

---

## Performance Testing

```php
final class CustomerSearchPerformanceTest extends ApiTestCase
{
    public function testSearchCustomersPerformance(): void
    {
        // Arrange: Create realistic dataset
        for ($i = 0; $i < 1000; $i++) {
            $this->createCustomer(['initials' => "Customer $i"]);
        }

        // Act: Measure search performance
        $start = microtime(true);
        $response = $this->client->request('GET', '/api/customers', [
            'query' => ['initials' => 'Customer 1']
        ]);
        $duration = (microtime(true) - $start) * 1000;

        // Assert: Should be fast
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertLessThan(100, $duration,
            "Search too slow: {$duration}ms"
        );
    }

    public function testSearchUsesIndex(): void
    {
        for ($i = 0; $i < 1000; $i++) {
            $this->createCustomer(['initials' => "Customer $i"]);
        }

        $this->enableQueryAnalysis();

        $this->client->request('GET', '/api/customers', [
            'query' => ['initials' => 'Customer 1']
        ]);

        $explain = $this->getLastQueryExplain();  // EXPLAIN (ANALYZE, FORMAT JSON)

        // Assert: Reads no whole table (a small table is always a Seq Scan)
        $this->assertStringNotContainsString('Seq Scan', json_encode($explain, JSON_THROW_ON_ERROR));
        $this->assertLessThan(100, $explain[0]['Execution Time']);
    }
}
```

---

## Common Questions

### Q: When should I run EXPLAIN?

**A**: Always run EXPLAIN when:

- Query takes >100ms
- Adding a new query pattern
- Suspecting index isn't being used
- Optimizing existing queries

### Q: What if an Index Scan shows high `Rows Removed by Filter`?

**A**: Index isn't selective enough. Consider:

- Multi-column index with better column order
- More specific query filters
- Different index strategy

### Q: Can I run EXPLAIN in production?

**A**: Yes, but:

- `EXPLAIN (ANALYZE)` executes the query; plain `EXPLAIN` shows only the plan
- Wrap a write in `BEGIN` and `ROLLBACK`, or use plain `EXPLAIN`
- Don't run on every request (performance overhead)
- Use selectively for debugging

### Q: How do I find ALL slow queries?

**A**: Use `pg_stat_statements` (setup in the [profiling guide](../reference/postgresql-profiling-guide.md)):

```sql
SELECT calls, mean_exec_time, max_exec_time, query
FROM pg_stat_statements
WHERE mean_exec_time > 100
ORDER BY mean_exec_time DESC;
```

---

## Next Steps

1. **Check for N+1 queries**: [n-plus-one-detection.md](n-plus-one-detection.md)
2. **Add missing indexes**: [index-strategies.md](../reference/index-strategies.md)
3. **Deploy safely**: [Safe Index Migrations](../SKILL.md#safe-index-migrations)
