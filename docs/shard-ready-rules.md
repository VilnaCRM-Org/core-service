# Shard-Ready Rules

Core Service stores all tenants in one PostgreSQL database. These six rules keep the schema and the queries ready for a later split of that database by tenant, without a rewrite. They also keep the data of tenants apart today.

They apply to every table, every migration and every query of a request or a message. Production runs plain PostgreSQL; [Citus](https://github.com/citusdata/citus) is used only in CI, to prove that the rules hold.

| Rule                                                  | Checked by                             |
| ----------------------------------------------------- | -------------------------------------- |
| 1. `tenant_id` in every key of a tenant table         | `make shard-rules`, `make citus-guard` |
| 2. One tenant filter for every query                  | `make shard-rules`, tests              |
| 3. ULID ids                                           | `make shard-rules`                     |
| 4. No joins across tenants on a request path          | `make shard-rules`                     |
| 5. Reference tables have no tenant and few writes     | `make shard-rules`, `make citus-guard` |
| 6. CI distributes the migrated schema on every change | `make citus-guard`                     |

## Rule 1: `tenant_id` in Every Key

The primary key, every unique key and every foreign key to another tenant table hold `tenant_id`. A database that is split by tenant can enforce only such keys.

Good, from `migrations/Version20261223000000.php`:

```sql
CREATE TABLE customers (
    tenant_id UUID NOT NULL,
    id UUID NOT NULL,
    -- ...
    PRIMARY KEY (tenant_id, id)
);
CREATE UNIQUE INDEX uniq_customers_email ON customers (tenant_id, email);
```

Bad: the email of one tenant would block the same email for all others, and the key cannot be split.

```sql
CREATE UNIQUE INDEX uniq_customers_email ON customers (email);
```

Indexes for filters start with `tenant_id` and end with `id`, because the API pages by ULID. The exception is the index behind a foreign key to a reference table, such as `idx_customers_type_id`: a delete in the reference table looks for rows of all tenants.

## Rule 2: One Tenant Filter

`TenantFilter` adds the tenant condition to every ORM query on a tenant table. `TenantFilterActivator` sets its tenant for each request and each message. Without a tenant the filter stays on and the query fails. No code builds its own tenant condition for reads, and no request or command carries a tenant that the client chose.

Good: the repository asks for the customer, and the filter adds the tenant.

```php
$this->findOneBy(['email' => strtolower($email)]);
```

Bad: both lines go past the filter.

```php
$entityManager->getFilters()->disable('tenant');
$entityManager->getConnection()->fetchAllAssociative('SELECT * FROM customers');
```

`CORE_TENANCY_MODE=single` puts every row under `CORE_DEFAULT_TENANT_ID`. In `multi` mode each business request is answered with 401 until the gateway contract defines a trusted source of the tenant. Never read the tenant from a plain request header.

## Rule 3: ULID Ids

The application creates every id. Two databases can then never create the same one, and rows can move between them.

Good: `id UUID NOT NULL`, filled with a ULID. The mapping uses the `ulid` type and the generator strategy `NONE`.

Bad: `id BIGSERIAL PRIMARY KEY`, or any other sequence.

## Rule 4: No Joins Across Tenants

A query that joins two tenant tables compares their `tenant_id`. Joins to a reference table are free.

Good:

```php
$builder->innerJoin('o.type', 'type');
$builder->innerJoin(Order::class, 'orders', 'WITH', 'orders.tenantId = o.tenantId AND orders.customer = o.ulid');
```

Bad:

```php
$builder->innerJoin(Order::class, 'orders', 'WITH', 'orders.customer = o.ulid');
```

Reports over all tenants do not belong on a request path.

## Rule 5: Reference Tables

`customer_statuses` and `customer_types` are shared by all tenants. They have no `tenant_id`, they stay small, and every split database keeps a full copy. A tenant table may refer to them; they never refer to a tenant table. Each write goes to every copy, so writes must stay rare.

Good: `status_id UUID NOT NULL REFERENCES customer_statuses (id) ON DELETE RESTRICT` in `customers`.

Bad: a `last_customer_id` column in `customer_types`.

## Rule 6: The CI Guard

`make citus-guard` runs all migrations on a one-node Citus container and distributes every table of `tests/Citus/tables.json`. It fails when a table cannot be distributed or is not in the list. `make citus-guard-negative` proves that the guard rejects broken tables.

The guard runs PostgreSQL 18, because no Citus release supports PostgreSQL 19 yet. A migration must therefore not use a feature that is new in PostgreSQL 19. The test suites run on PostgreSQL 19, the version of production. When Citus supports it, raise the image tag in `docker-compose.override.yml`.

## How to Add a Table

1. Decide whether it is a tenant table or a reference table.
2. Add `config/doctrine/<Entity>.orm.xml` and a new migration. Write the SQL literally, so that `scripts/check_shard_rules.py` can read it.
3. Add the table to `distributed` or `reference` in `tests/Citus/tables.json`. The `local` list is only for `doctrine_migration_versions`.
4. Run `make shard-rules`, `make migrations-diff-check`, `make citus-guard` and `make citus-guard-negative`.

If a class really has to use the database connection directly, add its path to `DIRECT_ACCESS_ALLOWED` in `scripts/check_shard_rules.py` and explain in the pull request why its SQL is safe.

The steps that lead to a split database, and when to take them, are in [performance.md](performance.md#scale-out-path).
