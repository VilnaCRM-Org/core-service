# PostgreSQL-Specific Features

## Overview

This guide covers PostgreSQL features and patterns when using Doctrine ORM in the VilnaCRM Core Service. The service runs on PostgreSQL 19.

## Shard-Ready Rules

One PostgreSQL server is enough today. The schema is written so that it can be distributed by tenant later without a schema change. The rules are in `docs/shard-ready-rules.md`:

1. Every tenant table has `tenant_id` in its primary key, in every unique key and in every foreign key to another tenant table.
2. There is one tenant filter: `TenantFilter`, which `TenantFilterActivator` points at the current tenant. Do not write tenant conditions by hand.
3. Ids are ULIDs that the application creates. Never use sequences, `SERIAL` or `IDENTITY`.
4. No query joins rows of different tenants.
5. Reference tables, such as `customer_types`, are shared by all tenants and have no `tenant_id`.
6. Every new table is listed in `tests/Citus/tables.json` as `distributed` or `reference`. The `local` list is only for `doctrine_migration_versions`.

**Checks**:

```bash
make shard-rules            # Reads the mapping, the migrations and src/; needs no database
make citus-guard            # Distributes the migrated schema on a Citus container
make citus-guard-negative   # Proves that the guard rejects tables that break the rules
```

The Citus guard runs PostgreSQL 18, so a migration must not use a feature that is new in PostgreSQL 19.

`make shard-rules` also rejects raw SQL and `getConnection()` in `src/`, because they go past the tenant filter. The few allowed files are listed in `scripts/check_shard_rules.py`.

## Custom Doctrine Types

All types are registered in `config/packages/doctrine.yaml`.

### ULID Type

**Location**: `src/Shared/Infrastructure/DoctrineType/UlidDbalType.php`

**Purpose**: Stores a ULID in a native `uuid` column (16 bytes)

**Characteristics**:

- 26-character string in PHP and in the API, `uuid` in the database
- Sortable by creation time
- The `uuid` byte order equals the text order of the ULID, so `ORDER BY id` is the cursor order of the API
- Globally unique, so no sequence is needed

**Usage in XML Mapping**:

```xml
<id name="ulid" type="ulid" column="id">
    <generator strategy="NONE" />
</id>
```

**In Entity**:

```php
use App\Shared\Domain\ValueObject\UlidInterface;

class CustomerType
{
    public function __construct(
        private string $value,
        private UlidInterface $ulid
    ) {
    }
}
```

The application layer creates the id: `UlidFactory` of Symfony makes it and `UlidTransformer::transformFromSymfonyUlid()` turns it into the domain `Ulid`.

**ULID Format**:

```
01HQ5ZK3M7RXVB8F2N1JYKC9TG
│├─────────┤│├──────────┤
││         ││
│Timestamp  │Random
```

In `psql` the same id looks like a UUID. Convert it in PHP:

```bash
docker compose exec php php -r 'require "vendor/autoload.php"; echo Symfony\Component\Uid\Ulid::fromString("01JKX8XGHVDZ46MWYMZT94YER4")->toRfc4122(), PHP_EOL;'
```

### Tenant Id Type

**Location**: `src/Shared/Infrastructure/DoctrineType/TenantIdDbalType.php`

**Purpose**: Stores the domain `TenantId`, which is also a ULID, in a native `uuid` column

**Usage in XML Mapping**:

```xml
<id name="tenantId" type="tenant_id" column="tenant_id">
    <generator strategy="NONE" />
</id>
```

The property must be called `tenantId`: `TenantFilter` looks for that field name.

### Timestamp Types

**Location**: `MillisecondDateTimeTzType.php` and `MillisecondDateTimeTzImmutableType.php` in the same directory

They replace the Doctrine types `datetimetz` and `datetimetz_immutable`. The column is `TIMESTAMP(3) WITH TIME ZONE`, and PHP always gets the value in UTC.

### Choosing an Id

| Use Case                  | Type        | Reason                                 |
| ------------------------- | ----------- | -------------------------------------- |
| Primary key of any table  | `ulid`      | Time-ordered, compact native `uuid`    |
| Public API identifiers    | `ulid`      | Shorter than a UUID, URL-friendly      |
| Tenant of a row           | `tenant_id` | Domain value object with validation    |
| Sequence or identity      | Never       | Not unique across shards               |
| Id that the database made | Never       | The application must know the id first |

## Indexes

Describe every index twice: in the XML mapping and in the migration, with the same name and the same columns. `make migrations-diff-check` fails when they differ.

### Index Types

#### Index for a Filter

An index of a tenant table starts with `tenant_id`, because the tenant filter is part of every query. It ends with `id`, because the API pages by ULID cursor.

```xml
<indexes>
    <index name="idx_customers_phone" columns="tenant_id,phone,id" />
</indexes>
```

**Migration SQL**:

```sql
CREATE INDEX idx_customers_phone ON customers (tenant_id, phone, id);
```

#### Unique Index

```xml
<unique-constraints>
    <unique-constraint name="uniq_customers_email" columns="tenant_id,email" />
</unique-constraints>
```

**Migration SQL**:

```sql
CREATE UNIQUE INDEX uniq_customers_email ON customers (tenant_id, email);
```

An email is unique inside one tenant. A unique key without `tenant_id` fails `make shard-rules`.

#### Multi-Column Index

```xml
<indexes>
    <index name="idx_customers_status_created" columns="tenant_id,status_id,created_at,id" />
</indexes>
```

**Migration SQL**:

```sql
CREATE INDEX idx_customers_status_created ON customers (tenant_id, status_id, created_at, id);
```

**Order Matters**: An index is used from left to right. With the tenant filter in place, this index supports:

- ✅ `status_id = ?`
- ✅ `status_id = ? AND created_at >= ?`
- ✅ `status_id = ? ORDER BY created_at DESC` (PostgreSQL reads an index in both directions)
- ❌ `created_at >= ?` (skips `status_id`)

#### Partial Index

Index only the rows that a query needs:

```xml
<index name="idx_customers_tax_id" columns="tenant_id,tax_id,id">
    <options>
        <option name="where">(tax_id IS NOT NULL)</option>
    </options>
</index>
```

**Migration SQL**:

```sql
CREATE INDEX idx_customers_tax_id ON customers (tenant_id, tax_id, id) WHERE (tax_id IS NOT NULL);
```

#### Index for a Foreign Key

PostgreSQL does not index the referencing column of a foreign key. A delete in `customer_types` looks for its customers without a tenant, so this index is the exception that has no `tenant_id`:

```xml
<index name="idx_customers_type_id" columns="type_id" />
```

#### Expiring Rows

PostgreSQL has no index that deletes old rows. Index the expiry column and delete in batches from a console command.

### Index Best Practices

**1. Index Frequently Queried Fields**: every API filter has its own index in `config/doctrine/Customer.orm.xml`.

**2. Use One Multi-Column Index for Fields That Are Filtered Together**:

```xml
<!-- ✅ For queries like: status = ? AND type = ? -->
<index name="idx_customers_status_type" columns="tenant_id,status_id,type_id,id" />
```

**3. Avoid Too Many Indexes**:

- Every index slows down writes
- Every index needs disk space and memory
- Remove an index that `pg_stat_user_indexes` shows as unused

**4. Create an Index on a Large Live Table Without Blocking Writes**: use `CREATE INDEX CONCURRENTLY` in a migration of its own. See [Large Live Tables](#large-live-tables).

**5. Use Unique Indexes for Constraints**: a validator alone cannot stop two requests at the same time. `OrmCustomerRepository` turns the `UniqueConstraintViolationException` into a `CustomerEmailAlreadyUsedException`.

## Embeddables

### One Value Object

An embeddable keeps a value object in columns of the entity table.

**Value Object**:

```php
<?php

declare(strict_types=1);

namespace App\Core\Customer\Domain\ValueObject;

final readonly class Address
{
    public function __construct(
        private ?string $street,
        private ?string $city,
        private ?string $country,
        private ?string $postalCode
    ) {
    }

    public function getStreet(): ?string
    {
        return $this->street;
    }

    // Other getters...

    public function equals(self $other): bool
    {
        return $this->street === $other->street
            && $this->city === $other->city
            && $this->country === $other->country
            && $this->postalCode === $other->postalCode;
    }
}
```

**XML Mapping, Address.orm.xml**:

```xml
<?xml version="1.0" encoding="UTF-8" ?>
<doctrine-mapping
  xmlns="http://doctrine-project.org/schemas/orm/doctrine-mapping"
  xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
  xsi:schemaLocation="http://doctrine-project.org/schemas/orm/doctrine-mapping
                      https://www.doctrine-project.org/schemas/orm/doctrine-mapping.xsd"
>
    <embeddable name="App\Core\Customer\Domain\ValueObject\Address">
        <field name="street" type="string" length="255" nullable="true" />
        <field name="city" type="string" length="255" nullable="true" />
        <field name="country" type="string" length="2" nullable="true" />
        <field name="postalCode" type="string" column="postal_code" length="20" nullable="true" />
    </embeddable>
</doctrine-mapping>
```

The mapping in `config/packages/doctrine.yaml` covers only the namespace `App\Core\Customer\Domain\Entity`. A class in another namespace needs its own mapping entry with its own `dir` and `prefix`.

**In Customer.orm.xml**:

```xml
<embedded name="address" class="App\Core\Customer\Domain\ValueObject\Address" />
```

**Migration SQL**:

```sql
ALTER TABLE customers
    ADD address_street VARCHAR(255) DEFAULT NULL,
    ADD address_city VARCHAR(255) DEFAULT NULL,
    ADD address_country VARCHAR(2) DEFAULT NULL,
    ADD address_postal_code VARCHAR(20) DEFAULT NULL;
```

**Note**: Doctrine always creates the embeddable object, also when every column is `NULL`. So give the value object nullable properties when the address is optional.

### Many Value Objects

Use a table of its own when the rows are filtered or grow without limit. Use a `jsonb` column when the list is small and always read as a whole:

```xml
<field name="tags" type="jsonb" nullable="true" />
```

**Migration SQL**:

```sql
ALTER TABLE customers ADD tags JSONB DEFAULT NULL;
```

The `jsonb` type gives PHP an array of plain values, so the entity builds its value objects from it.

## Associations

### Reference Table

`customer_types` and `customer_statuses` have no tenant. A plain foreign key is enough:

```xml
<many-to-one field="type" target-entity="App\Core\Customer\Domain\Entity\CustomerType" fetch="EAGER">
    <join-column name="type_id" referenced-column-name="id" nullable="false" on-delete="RESTRICT" />
</many-to-one>
```

- The entity holds a `CustomerType` object, not an IRI. API Platform turns it into an IRI or an embedded object.
- `fetch="EAGER"` avoids one query per customer.
- `ON DELETE RESTRICT` keeps a type that is in use. `OrmTypeRepository` turns the `ForeignKeyConstraintViolationException` into a `CustomerReferenceInUseException`.

### Another Tenant Table

The foreign key contains `tenant_id`, so a row can never point to another tenant:

```xml
<many-to-one field="customer" target-entity="App\Core\Customer\Domain\Entity\Customer">
    <join-columns>
        <join-column name="tenant_id" referenced-column-name="tenant_id" nullable="false" />
        <join-column name="customer_id" referenced-column-name="id" nullable="false" />
    </join-columns>
</many-to-one>
```

**Migration SQL**:

```sql
CONSTRAINT fk_orders_customer
    FOREIGN KEY (tenant_id, customer_id) REFERENCES customers (tenant_id, id)
```

A join to a tenant entity in DQL needs a condition on `tenantId`. `make shard-rules` checks it.

## Field Types Reference

| PHP Type            | Doctrine Type          | PostgreSQL Type               | Example                                |
| ------------------- | ---------------------- | ----------------------------- | -------------------------------------- |
| `string`            | `string`               | `VARCHAR(255) COLLATE "C"`    | `'text'`                               |
| `string`            | `text`                 | `TEXT`                        | `'long text'`                          |
| `int`               | `integer`              | `INT`                         | `42`                                   |
| `string`            | `decimal`              | `NUMERIC(10, 2)`              | `'3.14'`                               |
| `bool`              | `boolean`              | `BOOLEAN`                     | `true`                                 |
| `array`             | `jsonb`                | `JSONB`                       | `{"key": "value"}`                     |
| `DateTime`          | `datetimetz`           | `TIMESTAMP(3) WITH TIME ZONE` | `2026-01-01 00:00:00.000+00`           |
| `DateTimeImmutable` | `datetimetz_immutable` | `TIMESTAMP(3) WITH TIME ZONE` | `2026-01-01 00:00:00.000+00`           |
| `UlidInterface`     | `ulid`                 | `UUID`                        | `0194fa8e-c23b-6fc8-6a73-d4fe924f3b04` |
| `TenantId`          | `tenant_id`            | `UUID`                        | `0194fa8e-c23b-0000-0000-000000000000` |

Text columns use the `C` collation, because the API sorts text byte by byte. Add `<option name="collation">C</option>` to the field and `COLLATE "C"` to the migration.

## Transactions

`flush()` runs all pending changes in one transaction. That is enough for most use cases. For more than one flush:

```php
$this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($customer, $type): void {
    $entityManager->persist($type);
    $entityManager->persist($customer);
    // Commits if no exception is thrown
});
```

**Note**: A failed flush closes the entity manager. `BaseRepository` calls `resetManager()` before it reports the error, so the rest of the request can still use the database.

## Connection Pooler

In production the application connects through PgBouncer in transaction mode. Two transactions can use two different server connections, so do not use:

- `SET` for the session, or temporary tables
- Session advisory locks (`pg_advisory_lock`)
- `LISTEN` / `NOTIFY`
- Server-side cursors that stay open between transactions

`OrmCustomerRepository::findAllIterable()` shows the alternative to a cursor: it reads one page after the other. `make integration-tests-pooler` runs the integration tests through the pooler.

## Large Live Tables

A normal `CREATE INDEX` blocks writes until it is done. For a large table that is in use, write a migration that contains only this index:

```php
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270115000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index customers by status and creation time.';
    }

    public function isTransactional(): bool
    {
        return false; // CONCURRENTLY cannot run inside a transaction
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE INDEX CONCURRENTLY idx_customers_status_created ON customers (tenant_id, status_id, created_at, id)'
        );
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Migrations only add. Write a new migration instead.');
    }
}
```

If the build fails, PostgreSQL keeps an invalid index. Drop it with `DROP INDEX CONCURRENTLY` and run the migration again.

## Best Practices

### 1. Use Embeddables for Value Objects

```php
// ✅ GOOD: columns of the same row
private Address $address;

// ❌ BAD: a separate table for a value without identity
private string $addressId;
```

### 2. Use Associations for Entity References

```php
// ✅ GOOD: a foreign key protects the reference
private CustomerType $type;

// ❌ BAD: the database cannot check an IRI
private string $type = '/api/customer_types/01JKX8XGHVDZ46MWYMZT94YER4';
```

### 3. Index Frequently Queried Fields

```xml
<index name="idx_customers_status" columns="tenant_id,status_id,id" />
<unique-constraint name="uniq_customers_email" columns="tenant_id,email" />
```

### 4. Use ULIDs for Primary Keys

```xml
<id name="ulid" type="ulid" column="id">
    <generator strategy="NONE" />
</id>
```

### 5. Keep Rows Small

Every read of an entity loads all its columns. Move large values that are rarely needed to a table of their own.

## Next Steps

- Review [entity-creation-guide.md](entity-creation-guide.md) for entity creation workflow
- Check [repository-patterns.md](repository-patterns.md) for repository implementation
- See [reference/troubleshooting.md](reference/troubleshooting.md) for common issues
