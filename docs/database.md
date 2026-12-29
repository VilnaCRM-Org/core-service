# Database

Core Service persists customer-domain data in PostgreSQL 19 through Doctrine ORM. Mapping files live in `config/doctrine/`, migrations in `migrations/`, and repository implementations under the owning bounded context in `src/Core/Customer/Infrastructure/Repository/`.

## Table Ownership

| Domain concept  | Table               | Mapping file                             | Owning context  | Purpose                                         |
| --------------- | ------------------- | ---------------------------------------- | --------------- | ----------------------------------------------- |
| Customer        | `customers`         | `config/doctrine/Customer.orm.xml`       | `Core/Customer` | Main customer aggregate and contact fields      |
| Customer type   | `customer_types`    | `config/doctrine/CustomerType.orm.xml`   | `Core/Customer` | Classification values referenced by customers   |
| Customer status | `customer_statuses` | `config/doctrine/CustomerStatus.orm.xml` | `Core/Customer` | Lifecycle status values referenced by customers |

`customers` is a tenant table; the other two are reference tables that all tenants share. Every table follows the [shard-ready rules](shard-ready-rules.md).

The `Shared` and `Internal/HealthCheck` contexts own no tables. Shared classes provide cross-cutting abstractions, and the health check sends `SELECT 1`.

## Schema Source of Truth

The migrations create the schema, and the XML mappings describe it for the ORM. `make migrations-diff-check` fails when the two differ. Do not duplicate persistence rules in controllers or API Platform resources.

When changing persistence behavior:

1. Update the mapped domain entity and its XML mapping together.
2. Add a new migration. Never edit one that has been released.
3. When API-visible fields change, update validators and serialization metadata.
4. Adjust OpenAPI/GraphQL expectations to reflect API contract changes.
5. Revise this document for changes to tables, relations, indexes, or ownership rules.
6. Add or adjust tests that exercise repository and API behavior.

## Migrations

A migration only adds: the old and the new release run side by side during a rollout. To rename or remove a column, first add the new one, release the code that uses it, and drop the old one in a later release. There are no `down` migrations; a mistake is repaired by a new migration.

On a large table in production, create an index with `CREATE INDEX CONCURRENTLY` in a migration of its own whose `isTransactional()` returns `false`.

Migrations connect to PostgreSQL directly, not through the connection pooler. In the clusters a Job does this before each release ([platform.md](platform.md#database-migrations)). The service has a login of its own there, which owns no table. `app:database:grant-runtime-rights` gives it the rights on every table after the migrations, so a migration needs no `GRANT`.

`make shard-rules` refuses a new migration with `DROP TABLE`, `DROP COLUMN`, `TRUNCATE` or `DELETE FROM`. It finds the usual statements, not every way to delete data. A maintainer who has checked that no running release uses the data sets the label `approved-config-change` on the pull request; then run the failed job again. The label covers every commit of the pull request, so check the migrations again after a push. Locally, use `PR_LABELS=approved-config-change make shard-rules`. A migration that is already on `main` is not checked again.

## Identifiers

The service uses ULID-based identifiers in the domain model. They are stored in native `uuid` columns, which sort in the same order. API resources expose identifiers through API Platform IRIs such as `/api/customers/{ulid}`. The primary key of `customers` is `(tenant_id, id)`, but the tenant never appears in the API.

Keep identifier conversion at the application and infrastructure boundaries. Domain code should depend on typed value objects rather than raw request strings.

## Constraints

- An email is unique per tenant. A duplicate is reported as 422, also when two requests race for it.
- The `value` of a type is unique, and so is the `value` of a status. Both tables are shared by all tenants. The comparison is byte by byte, so `VIP` and `vip` differ. A duplicate is reported as 422; the unique index decides, so two racing requests cannot both win.
- A type or status that customers still use cannot be deleted. The API answers 409.
- Text is limited to 255 characters, sorts byte by byte (`COLLATE "C"`), and cannot contain a NUL character, which PostgreSQL does not store. The API answers 422.

## Indexing

Declare an index in the mapping and in a migration when a query needs stable performance. An index of a tenant table starts with `tenant_id` and ends with `id`, except the index behind a foreign key to a reference table. `tests/Integration/CustomerLargeCollectionTest.php` checks the plans of the existing filters with `EXPLAIN`. All search filters of customers are exact and use an index. The partial search on the `value` of types and statuses reads the whole table, which is small.

Before adding a new filter or sort option:

- confirm the query is part of the API contract
- add or reuse an index that supports the expected access pattern
- add load or API tests if the query is user-facing and performance-sensitive

## Duplicate type or status values

The migration that creates the unique indexes (`Version20261226120000`) fails on a database that already holds two types, or two statuses, with the same `value`. There is no live data, so no migration repairs this. Find the duplicates:

```sql
SELECT value, array_agg(id ORDER BY id) FROM customer_types GROUP BY value HAVING count(*) > 1;
SELECT value, array_agg(id ORDER BY id) FROM customer_statuses GROUP BY value HAVING count(*) > 1;
```

Then, for each value, either rename all rows but one, or merge them: point the customers of the extra rows (`customers.type_id` or `customers.status_id`) to the row you keep and delete the extra rows. Run the migration again.

## Connection Pooling

In production the application connects through PgBouncer in transaction mode. A server connection belongs to a client for one transaction only, so the code must not rely on a session: no `SET`, no session-level advisory locks, no `LISTEN`, no temporary tables and no cursors that outlive a transaction. PgBouncer needs `max_prepared_statements` above 0, because the driver uses prepared statements.

`make integration-tests-pooler` runs the integration tests through PgBouncer and rejects statements that keep session state.

## Local Schema Commands

For local and test environments, schema setup is wrapped by Make targets:

```bash
make start                 # start the stack and apply new migrations
make setup-test-db         # recreate the schema of the test environment
make migrations-migrate    # apply new migrations without losing data
make migrations-diff-check # compare the migrations with the mapping
```

`make setup-test-db` starts the required services, clears the test cache, drops the schema and runs every migration.

Do not use test schema reset commands against shared or production databases.

## Data Safety

Customer records can contain personal or business contact data. Treat database dumps, fixtures, logs, and test artifacts as sensitive unless they are explicitly synthetic.

Operational data-handling expectations are documented in [security.md](security.md) and [operational.md](operational.md).
