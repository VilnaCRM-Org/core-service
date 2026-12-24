# N+1 Query Detection and Fix

## Scenario

This repository maps `type` and `status` with `fetch="EAGER"`, so GET `/api/customers` is safe. The example shows what happens without it.

You've implemented GET `/api/customers` that returns customers with their types and statuses. Users complain it's slow. The statement log shows 201 database queries!

## Problem Description

```php
// Mapping without fetch="EAGER": Doctrine loads a type when the code first uses it
public function getCustomers(): array
{
    $customers = $this->customerRepository->findAll();  // 1 query

    $result = [];
    foreach ($customers as $customer) {
        $result[] = [
            'id' => $customer->getUlid(),
            'initials' => $customer->getInitials(),
            'type' => $customer->getType()->getValue(),     // 1 query per new type!
            'status' => $customer->getStatus()->getValue(), // 1 query per new status!
        ];
    }

    return $result;
}
```

**Result**: 1 + 100 + 100 = **201 queries** for 100 customers with 100 different types and statuses! Doctrine loads each type only once per request, so fewer different types mean fewer queries.

---

## Detection Steps

### Step 1: Find Lazy Associations in the Mapping

```bash
# Every association without fetch="EAGER" can cause an N+1 problem
grep -n "many-to-one\|one-to-many\|many-to-many" config/doctrine/*.orm.xml
```

### Step 2: Log Every Statement

```bash
docker compose exec database psql --username=core --dbname=core \
  --command="ALTER DATABASE core SET log_min_duration_statement = 0"

# The setting is for new connections
docker compose restart php
```

### Step 3: Run Endpoint and Analyze

```bash
# Run endpoint
curl -H "Authorization: Bearer $(make --silent dev-token)" http://localhost/api/customers

# Count equal statements
docker compose logs --since 1m --no-log-prefix database \
  | grep -oE "(execute [^:]+|statement): .*" | sed "s/^[^:]*: //" \
  | sort | uniq -c | sort -rn | head
```

PostgreSQL logs `parse`, `bind` and `execute` for one statement, so count only `execute`.

**Output** (shortened):

```text
100 SELECT t0.value AS value_1, t0.id AS id_2 FROM customer_types t0 WHERE t0.id = $1      🚨 Same query 100 times!
100 SELECT t0.value AS value_1, t0.id AS id_2 FROM customer_statuses t0 WHERE t0.id = $1   🚨 Same query 100 times!
  1 SELECT ... FROM customers t0 WHERE ((t0.tenant_id = '0194fa8e-c23b-0000-0000-000000000000'))
```

**Analysis**: Two queries are executed 100 times each → **N+1 problem!**

---

## Solutions

### Solution 1: Fetch Join

```php
// ✅ FIXED: Load the associations in the same query
/** @return list<Customer> */
public function findAllWithReferences(): array
{
    return $this->createQueryBuilder('customer')
        ->innerJoin('customer.type', 'type')
        ->addSelect('type')
        ->innerJoin('customer.status', 'status')
        ->addSelect('status')
        ->orderBy('customer.ulid', 'DESC')
        ->setMaxResults(100)
        ->getQuery()
        ->getResult();
}
```

`addSelect()` is important: a join without it does not load the association. The types and statuses are reference tables, so the joins need no tenant condition. A join to a tenant entity needs one; `make shard-rules` checks it.

**Result**: **1 query total**

---

### Solution 2: Batch Loading with `fetch="EAGER"`

```xml
<!-- ✅ What this repository does in config/doctrine/Customer.orm.xml -->
<many-to-one field="type" target-entity="App\Core\Customer\Domain\Entity\CustomerType" fetch="EAGER">
    <join-column name="type_id" referenced-column-name="id" nullable="false" on-delete="RESTRICT" />
</many-to-one>
```

```php
// No change in the code: Doctrine collects the ids and loads them together
$customers = $this->createQueryBuilder('customer')
    ->orderBy('customer.ulid', 'DESC')
    ->setMaxResults(100)
    ->getQuery()
    ->getResult();
```

Doctrine runs these statements:

```sql
SELECT ... FROM customers WHERE tenant_id = ... ORDER BY id DESC LIMIT 100;
SELECT ... FROM customer_types WHERE id IN ($1, $2, ...);
SELECT ... FROM customer_statuses WHERE id IN ($1, $2, ...);
```

It fits an association that almost every read needs. For other associations use a fetch join.

**Result**: **3 queries total**

---

### Solution 3: Projection Query

```php
// ✅ ALTERNATIVE: Read only the values that you need, without entities
/** @return list<array{initials: string, email: string, typeValue: string, statusValue: string}> */
public function findSummaries(): array
{
    return $this->createQueryBuilder('customer')
        ->select('customer.initials', 'customer.email')
        ->addSelect('type.value AS typeValue', 'status.value AS statusValue')
        ->innerJoin('customer.type', 'type')
        ->innerJoin('customer.status', 'status')
        ->orderBy('customer.ulid', 'DESC')
        ->setMaxResults(100)
        ->getQuery()
        ->getArrayResult();
}
```

Use DQL, not raw SQL: `TenantFilter` works only on DQL and repository methods.

**Result**: **1 query total** (most efficient!)

---

## Verification

### Step 1: Run Endpoint Again

```bash
curl -H "Authorization: Bearer $(make --silent dev-token)" http://localhost/api/customers
```

### Step 2: Check Query Count

```bash
docker compose logs --since 10s database | grep -cE "(execute [^:]+|statement): SELECT"
# Should be 3 (or 1 with a join)
```

### Step 3: Check Execution Time

```bash
docker compose logs --since 1m database | grep "duration:"
```

### Step 4: Reset the Logging

```sql
ALTER DATABASE core RESET log_min_duration_statement;
```

**Before fix**:

```json
{
  "totalQueries": 201,
  "totalTimeMs": 1250
}
```

**After fix (batch loading)**:

```json
{
  "totalQueries": 3,
  "totalTimeMs": 45
}
```

**Improvement**: 27x faster, 67x fewer queries! ✅

---

## Add Performance Test

```php
// tests/Performance/CustomerEndpointTest.php

final class CustomerEndpointTest extends ApiTestCase
{
    public function testGetCustomersHasNoN1Queries(): void
    {
        // Arrange: Create 50 customers with types and statuses
        for ($i = 0; $i < 50; $i++) {
            $this->createCustomer([
                'initials' => "Customer $i",
                'type' => $this->createCustomerTypeIri(),
                'status' => $this->createCustomerStatusIri(),
            ]);
        }

        // Act: Enable query counter
        $this->enableQueryCounter();

        $response = $this->client->request('GET', '/api/customers');

        // Assert: Should have minimal queries (not N+1)
        $queryCount = $this->getQueryCount();

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertLessThan(10, $queryCount,
            "N+1 query detected! Expected <10 queries, got {$queryCount}"
        );

        // Ideally should be 3 queries:
        // 1. Customers
        // 2. Types
        // 3. Statuses
        $this->assertEquals(3, $queryCount, 'Should use batch loading (3 queries)');
    }

    public function testGetCustomersPerformance(): void
    {
        // Arrange: Create realistic data set
        for ($i = 0; $i < 100; $i++) {
            $this->createCustomer();
        }

        // Act: Measure response time
        $start = microtime(true);
        $response = $this->client->request('GET', '/api/customers');
        $duration = (microtime(true) - $start) * 1000;

        // Assert: Should respond quickly
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertLessThan(200, $duration,
            "GET /api/customers too slow: {$duration}ms"
        );
    }
}
```

---

## Common Questions

### Q: How do I know if I have an N+1 problem?

**A**: Look for these signs:

- Query count grows with data size (100 items = 100+ queries)
- Same query executed many times with different parameters
- Queries inside `foreach` loops in your code
- The statement log shows a high query count for simple operations

### Q: Which solution should I use?

**A**:

- **Fetch join (Solution 1)**: Simplest, for one query that needs the association
- **Batch loading (Solution 2)**: For an association that almost every read needs
- **Projection (Solution 3)**: Best performance, returns arrays instead of entities

Choose based on your comfort level and requirements.

### Q: What if I can't use eager loading?

**A**: Use batch loading (Solution 2). Always better than N+1 queries.

### Q: How do I test for N+1 in CI?

**A**: Add query count assertions to your tests (see "Add Performance Test" section above).

### Q: What's an acceptable query count?

**A**: Target <5 queries per endpoint, max 10. Never 100+!

---

## Next Steps

1. **Run EXPLAIN on remaining queries**: See [slow-query-analysis.md](slow-query-analysis.md)
2. **Check for missing indexes**: See [index-strategies.md](../reference/index-strategies.md)
3. **Add load tests**: Use [load-testing skill](../../load-testing/SKILL.md)
4. **Monitor in production**: Set up query monitoring

---

## Prevention Checklist

After fixing N+1:

- [ ] Statement log shows expected query count (<10)
- [ ] Performance test added to prevent regression
- [ ] Code review to check for similar patterns elsewhere
- [ ] Documentation updated with eager loading pattern
- [ ] Team informed about N+1 anti-pattern
