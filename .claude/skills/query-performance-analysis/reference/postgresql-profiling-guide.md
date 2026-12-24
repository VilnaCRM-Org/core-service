# PostgreSQL Profiling Complete Guide

## Overview

PostgreSQL has three tools for performance analysis. Use them together to detect slow queries and N+1 problems:

- **Statement log** (`log_min_duration_statement`): writes statements with their duration to the server log
- **`pg_stat_statements`**: adds up calls, time and buffers for each kind of statement
- **`EXPLAIN (ANALYZE, BUFFERS)`**: shows how PostgreSQL runs one statement

## Logging Levels

| `log_min_duration_statement` | Description          | Use Case              | Performance Impact |
| ---------------------------- | -------------------- | --------------------- | ------------------ |
| `-1`                         | Off (Default)        | No analysis           | None               |
| `200` (milliseconds)         | Slow statements only | Production Monitoring | Minimal            |
| `0`                          | All statements       | Development/Debugging | High               |

## Enable the Statement Log

### Development (All Queries)

```bash
docker compose exec database psql --username=core --dbname=core \
  --command="ALTER DATABASE core SET log_min_duration_statement = 0"

# The setting is for new connections, so restart the PHP worker
docker compose restart php
```

### Production (Slow Queries Only)

```sql
-- Log only statements slower than 200ms
ALTER DATABASE core SET log_min_duration_statement = 200;
```

Set it on the server, not in the application. Production connects through PgBouncer in transaction mode, so a `SET` in the session does not stay with the client.

### Check Status

```sql
-- In a new session
SHOW log_min_duration_statement;

-- Output:
--  log_min_duration_statement
-- ----------------------------
--  0
```

## Enable pg_stat_statements

The extension must be loaded when the server starts. The local compose file does not load it. Enable it once in your local database:

```bash
docker compose exec database psql --username=core --dbname=core \
  --command="ALTER SYSTEM SET shared_preload_libraries = 'pg_stat_statements'"
docker compose restart database
docker compose exec database psql --username=core --dbname=core \
  --command="CREATE EXTENSION IF NOT EXISTS pg_stat_statements"
```

`make setup-test-db` and `make reset-db` drop the database, so create the extension again after them. In production, set the library in the server configuration.

## Statement Log

The log of the container holds the statements.

### View Recent Queries

```bash
docker compose logs --since 1m database | grep "duration:"
```

### View Slow Queries

```sql
SELECT calls, mean_exec_time, max_exec_time, query
FROM pg_stat_statements
WHERE mean_exec_time > 100
ORDER BY mean_exec_time DESC;
```

### Find Specific Operations

```sql
-- Find queries on the 'customers' table
SELECT calls, mean_exec_time, query
FROM pg_stat_statements
WHERE query ILIKE 'select%from customers%';

-- Find updates
SELECT calls, mean_exec_time, query
FROM pg_stat_statements
WHERE query ILIKE 'update%';

-- Find inserts
SELECT calls, mean_exec_time, query
FROM pg_stat_statements
WHERE query ILIKE 'insert%';
```

## pg_stat_statements Columns

### Key Columns

| Column              | Meaning                                         |
| ------------------- | ----------------------------------------------- |
| `query`             | Statement with `$1`, `$2` instead of the values |
| `calls`             | How often it ran                                |
| `mean_exec_time`    | Average execution time in milliseconds          |
| `max_exec_time`     | Slowest execution in milliseconds               |
| `total_exec_time`   | Sum of all executions in milliseconds           |
| `rows`              | Rows returned or changed, all calls together    |
| `shared_blks_hit`   | Pages found in the cache                        |
| `shared_blks_read`  | Pages read from disk or from the system cache   |
| `temp_blks_written` | Pages written because a sort did not fit        |

## Common Analysis Queries

### Find N+1 Patterns

```sql
-- Start with empty statistics, then call the endpoint once
SELECT pg_stat_statements_reset();

SELECT calls, mean_exec_time, total_exec_time, query
FROM pg_stat_statements
WHERE calls > 10 -- Queries executed >10 times
ORDER BY calls DESC;

-- Look for high "calls" values = repeated queries = N+1 problem!
```

### Find Sequential Scans

```sql
-- Find tables that are read from start to end
SELECT relname, seq_scan, seq_tup_read, idx_scan, n_live_tup
FROM pg_stat_user_tables
WHERE n_live_tup > 1000 -- Tables with >1000 rows
ORDER BY seq_tup_read DESC;
```

### Find Inefficient Queries

```sql
-- Find queries that read many pages for few rows
SELECT calls, rows,
       round((shared_blks_hit + shared_blks_read)::numeric / greatest(rows, 1), 1) AS pages_per_row,
       query
FROM pg_stat_statements
ORDER BY pages_per_row DESC
LIMIT 10;
```

### Find Slowest Queries

```sql
SELECT max_exec_time, calls, query
FROM pg_stat_statements
ORDER BY max_exec_time DESC
LIMIT 10;
```

### Queries by Time Range

`pg_stat_statements` has no time of each call. Use the log:

```bash
docker compose logs --since 2026-01-15T10:00:00Z --until 2026-01-15T11:00:00Z database | grep "duration:"
```

### Find Unused Indexes

```sql
SELECT relname, indexrelname, idx_scan, pg_size_pretty(pg_relation_size(indexrelid)) AS size
FROM pg_stat_user_indexes
WHERE idx_scan = 0
ORDER BY pg_relation_size(indexrelid) DESC;
```

## EXPLAIN

```sql
EXPLAIN (ANALYZE, BUFFERS)
SELECT * FROM customers
WHERE tenant_id = '0194fa8e-c23b-0000-0000-000000000000' AND phone = '+380501234567'
ORDER BY id DESC LIMIT 30;
```

- Always add the condition on `tenant_id`. `TenantFilter` adds it in the application, and without it you get a different plan.
- `EXPLAIN (ANALYZE)` executes the statement. Put a write between `BEGIN` and `ROLLBACK`.
- Test with a realistic number of rows. PostgreSQL reads a small table with a `Seq Scan`, also when an index exists.

**See**: [slow-query-analysis.md](../examples/slow-query-analysis.md) for a full example.

## Performance Summary

```sql
-- Get overall statistics
SELECT split_part(query, ' ', 1) AS operation,
       sum(calls) AS calls,
       round((sum(total_exec_time) / sum(calls))::numeric, 1) AS avg_ms,
       round(max(max_exec_time)::numeric, 1) AS max_ms,
       round(sum(total_exec_time)::numeric) AS total_ms
FROM pg_stat_statements
GROUP BY operation
ORDER BY total_ms DESC;
```

**Output Example**:

```text
 operation | calls | avg_ms | max_ms | total_ms
-----------+-------+--------+--------+----------
 SELECT    |  1532 |   45.2 | 2847.0 |    69246
 INSERT    |   245 |   12.5 |   88.3 |     3063
```

## Managing the Statistics

### Clear the Statistics

```sql
SELECT pg_stat_statements_reset();
```

### Turn Off the Statement Log

```sql
ALTER DATABASE core RESET log_min_duration_statement;
```

### Sampling (Production)

```sql
-- Log all statements slower than 200ms, and 10% of those slower than 100ms
ALTER DATABASE core SET log_min_duration_statement = 200;
ALTER DATABASE core SET log_min_duration_sample = 100;
ALTER DATABASE core SET log_statement_sample_rate = 0.1;
```

## Integration with PHP

### Count Queries in Tests

Raw SQL is fine in `tests/`. In `src/`, `make shard-rules` rejects it.

```php
use Doctrine\DBAL\Connection;

final readonly class StatementStatistics
{
    public function __construct(private Connection $connection)
    {
    }

    public function reset(): void
    {
        $this->connection->executeQuery('SELECT pg_stat_statements_reset()');
    }

    /** @return list<array<string, mixed>> */
    public function slowQueries(): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT calls, mean_exec_time, query FROM pg_stat_statements
             WHERE mean_exec_time > 100 ORDER BY mean_exec_time DESC LIMIT 10'
        );
    }

    public function queryCount(string $table): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COALESCE(SUM(calls), 0) FROM pg_stat_statements WHERE query ILIKE :pattern',
            ['pattern' => "select%from {$table} %"]
        );
    }
}
```

```php
$this->statistics->reset();
$this->client->request('GET', '/api/customers');

self::assertLessThanOrEqual(10, $this->statistics->queryCount('customer_types'), 'N+1 query detected!');
```

This needs the `pg_stat_statements` extension in the test database.

## Best Practices

### DO

✅ Log all statements in development during an analysis
✅ Use a high threshold in production (200-500ms)
✅ Reset the statistics before each measurement
✅ Use sampling in production (`log_statement_sample_rate = 0.1`)
✅ Analyze the statements after implementing new features
✅ Set an appropriate threshold per environment

### DON'T

❌ Leave `log_min_duration_statement = 0` enabled in production (performance impact)
❌ Set the threshold too low in production (<100ms = noise)
❌ Forget that the log contains parameter values, which can be personal data
❌ Run `EXPLAIN (ANALYZE)` on every request in production
❌ Ignore repeated query patterns

## Profiling Workflow

### Development Workflow

1. **Log all statements** (`log_min_duration_statement = 0`)
2. **Run endpoint/feature**
3. **Analyze the log or `pg_stat_statements`**
4. **Fix issues** (N+1, slow queries, missing indexes)
5. **Reset the statistics**
6. **Re-test**
7. **Verify improvements**

### Production Monitoring

1. **Log slow statements** (200ms threshold, sample rate 0.1)
2. **Export `pg_stat_statements`** periodically to monitoring system
3. **Alert on slow queries**
4. **Investigate patterns**
5. **Fix in development**
6. **Deploy fixes**

## Common Patterns to Look For

### 🚨 Red Flag #1: High Query Count

```text
calls: 100+ for same query pattern in one request
→ N+1 problem!
```

### 🚨 Red Flag #2: Sequential Scan

```text
Seq Scan on customers (large table)
→ Missing index!
```

### 🚨 Red Flag #3: Many Dropped Rows

```text
Rows Removed by Filter: 9990, rows: 10
→ Inefficient index or query!
```

### 🚨 Red Flag #4: Slow Execution

```text
Execution Time: >1000 ms
→ Needs optimization!
```

## Troubleshooting

**Issue**: The log shows no statements

**Solution**:

```bash
# The setting is for new connections only
docker compose restart php

# Check the value in a new session
docker compose exec database psql --username=core --dbname=core \
  --command="SHOW log_min_duration_statement"
```

---

**Issue**: `pg_stat_statements must be loaded via "shared_preload_libraries"`

**Solution**: Set the library and restart the server. See [Enable pg_stat_statements](#enable-pg_stat_statements).

---

**Issue**: Can't find specific queries

**Solution**:

```sql
-- Doctrine uses aliases (t0, c0_), so search for the table name
SELECT calls, query FROM pg_stat_statements WHERE query ILIKE '%customers%';

-- Check that you look at the right database
SELECT current_database();
```

## External Resources

- **[pg_stat_statements](https://www.postgresql.org/docs/current/pgstatstatements.html)**
- **[Logging Configuration](https://www.postgresql.org/docs/current/runtime-config-logging.html)**
- **[Using EXPLAIN](https://www.postgresql.org/docs/current/using-explain.html)**
