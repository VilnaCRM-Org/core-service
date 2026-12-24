# Index Selection Strategies

Quick guide for choosing the right index type and structure.

## When to Add an Index

Add an index when:

- Query filters on a column (`WHERE status_id = ?`)
- Query sorts on a column (`ORDER BY created_at DESC`)
- Query uses both filter and sort on same fields
- EXPLAIN shows a `Seq Scan` on a large table
- Query execution time >100ms

**Don't index**:

- Fields that are rarely queried
- Fields with very low cardinality (e.g., boolean with only 2 values)
- Tables with <1000 rows (usually fast enough without indexes)

---

## Tenant First, Id Last

Every index of a tenant table starts with `tenant_id`, because `TenantFilter` adds this condition to every query. It ends with `id`, because the API pages by ULID cursor. Reference tables, such as `customer_types`, have no `tenant_id`. The only exception is the index for a foreign key to a reference table, for example `(type_id)`.

Write each index in the XML mapping **and** in a migration, with the same name. The examples show the mapping. They use column names, not property names.

---

## Index Type Selection

### Single Filter Index

**When**: Queries filter/sort on ONE field

```xml
<index name="idx_customers_phone" columns="tenant_id,phone,id" />
```

**Use cases**:

- `WHERE phone = '+380501234567'`
- `ORDER BY created_at DESC` with an index on `created_at`

---

### Multi-Column Index

**When**: Queries filter/sort on MULTIPLE fields

```xml
<index name="idx_customers_status_type_created" columns="tenant_id,status_id,type_id,created_at,id" />
```

**Use cases**:

- `WHERE status_id = ? AND type_id = ?`
- `WHERE status_id = ? AND type_id = ? ORDER BY created_at DESC`

**IMPORTANT**: Column order matters!

- `tenant_id` first
- Equality filters before range filters
- Sort columns after the equality filters, `id` last

---

### Trigram Index (GIN)

**When**: "Contains" search on text columns

```sql
CREATE EXTENSION IF NOT EXISTS pg_trgm;
CREATE EXTENSION IF NOT EXISTS btree_gin;
CREATE INDEX idx_customers_initials_trgm ON customers USING gin (tenant_id, initials gin_trgm_ops);
```

**Use cases**:

- Search functionality
- `LIKE '%term%'` and `ILIKE` queries

**Limitations**:

- The XML mapping cannot describe the operator class
- Bigger and slower to update than a B-tree index
- Gives no sort order

A prefix search (`LIKE 'term%'`) needs only the B-tree index, because text columns use the collation `C`.

---

### Unique Index

**When**: Field must be unique (like email, username)

```xml
<unique-constraints>
    <unique-constraint name="uniq_customers_email" columns="tenant_id,email" />
</unique-constraints>
```

**Use cases**:

- Enforcing uniqueness at database level, inside one tenant
- Natural keys (email, username)

`make shard-rules` rejects a unique key of a tenant table without `tenant_id`.

---

### Partial Index

**When**: Queries need only some of the rows

```xml
<index name="idx_customers_tax_id" columns="tenant_id,tax_id,id">
    <options>
        <option name="where">(tax_id IS NOT NULL)</option>
    </options>
</index>
```

**Use cases**:

- Optional columns
- Reduces index size
- Rows outside the condition aren't indexed

---

## Multi-Column Index Order

**Rule**: `tenant_id` → Equality → Sort → Range → `id`

### Example Query

```sql
SELECT * FROM customers
WHERE tenant_id = ?            -- Tenant filter
  AND status_id = ?            -- Equality
  AND type_id = ?              -- Equality
ORDER BY created_at DESC, id DESC;  -- Sort
```

### Optimal Index

```xml
<!-- tenant, equality, equality, sort, cursor -->
<index name="idx_customers_status_type_created" columns="tenant_id,status_id,type_id,created_at,id" />
```

PostgreSQL reads an index in both directions, so the order `DESC` needs no index of its own.

### Why This Order?

1. **Equality fields** narrow down results fastest
2. **Sort fields** can use index for sorting
3. **Range fields** limit how subsequent fields in the index can be used for filtering (though those fields may still be used for sorting in some cases)

---

## Index Prefix Rule

A multi-column index can be used for queries on its **prefixes**. The tenant condition is always there.

**Index**: `(tenant_id, status_id, type_id, created_at, id)`

**Can be used for**:

- ✅ `status_id = ?`
- ✅ `status_id = ? AND type_id = ?`
- ✅ `status_id = ? AND type_id = ? AND created_at >= ?`

**Cannot be used efficiently for**:

- ❌ `type_id = ?` (skips `status_id`)
- ❌ `created_at >= ?` (skips `status_id` and `type_id`)
- ❌ `type_id = ? AND created_at >= ?` (skips `status_id`)

PostgreSQL 18 and later can skip a leading column with few different values. Do not plan an index around it; check the plan with EXPLAIN.

---

## Common Patterns

### Pattern 1: Status Filter + Date Sort

**Query**: Customers with one status, newest first

```sql
WHERE status_id = ? ORDER BY created_at DESC, id DESC
```

**Index**:

```xml
<index name="idx_customers_status_created" columns="tenant_id,status_id,created_at,id" />
```

---

### Pattern 2: Multiple Filters

**Query**: Filter by status and type

```sql
WHERE status_id = ? AND type_id = ? ORDER BY id DESC
```

**Index**:

```xml
<index name="idx_customers_status_type" columns="tenant_id,status_id,type_id,id" />
```

---

### Pattern 3: Range Query + Sort

**Query**: Recent customers from last week

```sql
WHERE created_at >= ? ORDER BY created_at DESC, id DESC
```

**Index**:

```xml
<index name="idx_customers_created_at" columns="tenant_id,created_at,id" />
```

---

### Pattern 4: Unique Lookup

**Query**: Find by email

```sql
WHERE email = 'user@example.com'
```

**Index**:

```xml
<unique-constraint name="uniq_customers_email" columns="tenant_id,email" />
```

---

## Decision Flowchart

```
Does query filter on ONE field?
├─ Yes → (tenant_id, field, id)
└─ No
    ├─ Does query filter on MULTIPLE fields?
    │   └─ Yes → Multi-column index (tenant → equality → sort → range → id)
    └─ Does query search inside a text?
        └─ Yes → Trigram index (GIN)
```

---

## Performance Considerations

### Index Size

- Each index consumes disk space and RAM
- Target: 3-5 indexes per table max
- Remove unused indexes

### Write Performance

- More indexes = slower writes
- Balance read vs write performance
- Use `SELECT pg_size_pretty(pg_indexes_size('customers'))` to check index size

### Index Selectivity

- High cardinality fields make good indexes
- Low cardinality fields (e.g., boolean) are poor indexes
- Example:
  - ✅ Good: `email` (unique values)
  - ❌ Poor: `confirmed` (only true/false)

---

## Verification Steps

After creating an index:

1. **Verify index exists and is valid**:

   ```sql
   \d customers
   ```

2. **Verify index is used**:

   ```sql
   EXPLAIN (ANALYZE, BUFFERS)
   SELECT * FROM customers
   WHERE tenant_id = '0194fa8e-c23b-0000-0000-000000000000' AND phone = '+380501234567'
   ORDER BY id DESC LIMIT 30;
   -- Look for "Index Scan" and the index name
   ```

3. **Measure performance**: `Execution Time` should be <100ms

4. **Check the rules**: `make migrations-diff-check` and `make shard-rules`

---

## Anti-Patterns

### ❌ Anti-Pattern 1: Too Many Indexes

**Problem**: 10+ indexes on one table

**Impact**: Slow writes, high memory usage

**Solution**: Remove unused indexes (`idx_scan = 0` in `pg_stat_user_indexes`), consolidate similar indexes

---

### ❌ Anti-Pattern 2: Wrong Multi-Column Index Order

**Problem**: Sort column before equality columns

```xml
<!-- ❌ BAD -->
<index name="idx_customers_created_status" columns="tenant_id,created_at,status_id,id" />
```

**Solution**: Equality fields first

```xml
<!-- ✅ GOOD -->
<index name="idx_customers_status_created" columns="tenant_id,status_id,created_at,id" />
```

---

### ❌ Anti-Pattern 3: Indexing Low-Cardinality Fields

**Problem**: Index on boolean or enum with few values

```xml
<!-- ❌ BAD: Only 2 possible values -->
<index name="idx_customers_confirmed" columns="tenant_id,confirmed" />
```

**Solution**: Use a multi-column index with a more selective column, or a partial index. An index that ends with `id`, such as `idx_customers_confirmed (tenant_id, confirmed, id)`, is useful: it gives the cursor order of the page

---

### ❌ Anti-Pattern 4: Duplicate Indexes

**Problem**: Multiple similar indexes

```xml
<!-- ❌ BAD: First index is redundant -->
<index name="idx_customers_status" columns="tenant_id,status_id" />
<index name="idx_customers_status_type" columns="tenant_id,status_id,type_id,id" />
```

**Solution**: Keep only the longer index (covers both cases due to prefix rule). Exception: a filter that sorts by `id` needs its own `(tenant_id, status_id, id)`

---

## External Resources

- **[PostgreSQL Index Types](https://www.postgresql.org/docs/current/indexes-types.html)**
- **[Multicolumn Indexes](https://www.postgresql.org/docs/current/indexes-multicolumn.html)**
- **[Trigram Indexes](https://www.postgresql.org/docs/current/pgtrgm.html)**
