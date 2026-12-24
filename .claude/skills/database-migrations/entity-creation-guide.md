# Entity Creation Guide

## Complete Workflow

This guide walks through the complete process of creating a new entity in the VilnaCRM Core Service using Hexagonal Architecture and PostgreSQL.

## Step 1: Define Entity in Domain Layer

### Location

`src/{Context}/Domain/Entity/{EntityName}.php`

Example: `src/Core/Customer/Domain/Entity/Customer.php`

### Entity Class Structure

```php
<?php

declare(strict_types=1);

namespace App\Core\Customer\Domain\Entity;

use App\Shared\Domain\ValueObject\TenantId;
use App\Shared\Domain\ValueObject\UlidInterface;
use DateTime;
use DateTimeImmutable;

class Customer implements CustomerInterface
{
    private DateTimeImmutable $createdAt;
    private DateTime $updatedAt;

    public function __construct(
        private string $initials,
        private string $email,
        private string $phone,
        private string $leadSource,
        private CustomerType $type,
        private CustomerStatus $status,
        private bool $confirmed,
        private UlidInterface $ulid,
        private TenantId $tenantId,
        ?DateTimeImmutable $createdAt = null
    ) {
        $this->createdAt = $createdAt ?? new DateTimeImmutable();
        $this->updatedAt = new DateTime();
    }

    public function getUlid(): string
    {
        return (string) $this->ulid;
    }

    public function getTenantId(): TenantId
    {
        return $this->tenantId;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getType(): CustomerType
    {
        return $this->type;
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTime
    {
        return $this->updatedAt;
    }

    // Other getters...

    public function update(CustomerUpdate $updateData): void
    {
        $this->initials = $updateData->newInitials;
        $this->email = strtolower($updateData->newEmail);
        $this->phone = $updateData->newPhone;
        $this->leadSource = $updateData->newLeadSource;
        $this->type = $updateData->newType;
        $this->status = $updateData->newStatus;
        $this->confirmed = $updateData->newConfirmed;
        $this->updatedAt = new DateTime();
    }
}
```

### Key Principles

#### 1. No Doctrine Annotations

- Keep domain layer clean
- Use XML mappings for infrastructure concerns

#### 2. Immutable by Default

- Use `private` properties
- Return new instances for modifications when appropriate
- Update `updatedAt` timestamp when state changes

#### 3. Explicit Getters

- Provide clear, type-safe getters
- Use `is*()` for boolean properties

#### 4. Business Logic in Domain

- Encapsulate state changes in methods
- Validate business rules in entity methods

#### 5. Tenant and ULID

- An entity of a tenant table has a `tenantId` property; the factory gets it from `TenantIdResolverInterface`
- The application creates the ULID before the entity is saved
- A reference entity, such as `CustomerType`, has no `tenantId`

## Step 2: Create XML Mapping

### Location

`config/doctrine/{Entity}.orm.xml`

Example: `config/doctrine/Customer.orm.xml`

The mapping entry in `config/packages/doctrine.yaml` covers the namespace `App\Core\Customer\Domain\Entity`. An entity in another namespace needs its own entry with its own `dir` and `prefix`. `scripts/check_shard_rules.py` reads only `config/doctrine/*.orm.xml`, so extend it when you add a directory.

### Complete XML Mapping

```xml
<?xml version="1.0" encoding="UTF-8" ?>
<doctrine-mapping
  xmlns="http://doctrine-project.org/schemas/orm/doctrine-mapping"
  xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
  xsi:schemaLocation="http://doctrine-project.org/schemas/orm/doctrine-mapping
                      https://www.doctrine-project.org/schemas/orm/doctrine-mapping.xsd"
>
    <entity name="App\Core\Customer\Domain\Entity\Customer" table="customers">
        <!-- Filter indexes: tenant_id first, id last -->
        <indexes>
            <index name="idx_customers_created_at" columns="tenant_id,created_at,id" />
            <index name="idx_customers_status" columns="tenant_id,status_id,id" />
            <!-- For the foreign key: deleting a status looks for its customers -->
            <index name="idx_customers_status_id" columns="status_id" />
        </indexes>

        <!-- Unique key: contains tenant_id -->
        <unique-constraints>
            <unique-constraint name="uniq_customers_email" columns="tenant_id,email" />
        </unique-constraints>

        <!-- Primary key -->
        <id name="tenantId" type="tenant_id" column="tenant_id">
            <generator strategy="NONE" />
        </id>
        <id name="ulid" type="ulid" column="id">
            <generator strategy="NONE" />
        </id>

        <!-- Text fields -->
        <field name="email" type="string" length="255">
            <options><option name="collation">C</option></options>
        </field>
        <field name="leadSource" type="string" column="lead_source" length="255">
            <options><option name="collation">C</option></options>
        </field>

        <!-- Boolean fields -->
        <field name="confirmed" type="boolean" />

        <!-- Timestamps -->
        <field name="createdAt" type="datetimetz_immutable" column="created_at" />
        <field name="updatedAt" type="datetimetz" column="updated_at" />

        <!-- Reference tables -->
        <many-to-one field="status" target-entity="App\Core\Customer\Domain\Entity\CustomerStatus" fetch="EAGER">
            <join-column name="status_id" referenced-column-name="id" nullable="false" on-delete="RESTRICT" />
        </many-to-one>
    </entity>
</doctrine-mapping>
```

The real file also maps `initials`, `phone` and `type` in the same way.

### Field Mapping Reference

| PHP Type            | Doctrine Type          | Column Convention           |
| ------------------- | ---------------------- | --------------------------- |
| `string`            | `string`               | `snake_case`                |
| `int`               | `integer`              | `snake_case`                |
| `float`             | `float`                | `snake_case`                |
| `bool`              | `boolean`              | `snake_case`                |
| `DateTimeImmutable` | `datetimetz_immutable` | `{field}_at` for timestamps |
| `DateTime`          | `datetimetz`           | `{field}_at` for timestamps |
| `array`             | `jsonb`                | `snake_case`                |
| `UlidInterface`     | `ulid`                 | `id`                        |
| `TenantId`          | `tenant_id`            | `tenant_id`                 |

### ID Strategy Options

**`strategy="NONE"`** (Required):

- Generate the ULID in application code
- Use the `ulid` type for time-ordered ids in a native `uuid` column
- Full control over ID generation

```xml
<id name="ulid" type="ulid" column="id">
    <generator strategy="NONE" />
</id>
```

**`AUTO`, `SEQUENCE` and `IDENTITY`** (Forbidden):

- The database generates the id, so it is not unique across shards
- `make shard-rules` rejects them

## Step 3: Configure API Platform Resource

### Location

`config/api_platform/resources/{resource}.yaml`

Example: `config/api_platform/resources/customer.yaml`

### Basic Configuration

```yaml
App\Core\Customer\Domain\Entity\Customer:
  shortName: Customer
  description: 'Customer resource for VilnaCRM'

  normalizationContext:
    groups: ['customer:read']

  denormalizationContext:
    groups: ['customer:write']

  operations:
    get_collection:
      class: 'ApiPlatform\Metadata\GetCollection'
      uriTemplate: '/customers'
      paginationEnabled: true
      paginationItemsPerPage: 30
      filters: ['customer.orm.order', 'customer.orm.search', 'customer.orm.boolean']

    get:
      class: 'ApiPlatform\Metadata\Get'
      uriTemplate: '/customers/{id}'

    post:
      class: 'ApiPlatform\Metadata\Post'
      uriTemplate: '/customers'
      input: 'App\Core\Customer\Application\DTO\CreateCustomerDto'
      processor: 'App\Core\Customer\Application\Processor\CreateCustomerProcessor'

    patch:
      class: 'ApiPlatform\Metadata\Patch'
      uriTemplate: '/customers/{id}'
      input: 'App\Core\Customer\Application\DTO\UpdateCustomerDto'
      processor: 'App\Core\Customer\Application\Processor\UpdateCustomerProcessor'

    delete:
      class: 'ApiPlatform\Metadata\Delete'
      uriTemplate: '/customers/{id}'
      processor: 'App\Core\Customer\Application\Processor\DeleteCustomerProcessor'
```

### With GraphQL Support

```yaml
App\Core\Customer\Domain\Entity\Customer:
  shortName: Customer

  # REST operations (as above)
  operations:
    # ... REST operations

  # GraphQL operations
  graphqlOperations:
    query:
      class: 'ApiPlatform\Metadata\GraphQl\Query'

    queryCollection:
      class: 'ApiPlatform\Metadata\GraphQl\QueryCollection'
      paginationType: 'page'

    create:
      class: 'ApiPlatform\Metadata\GraphQl\Mutation'
      name: 'createCustomer'
      resolver: 'App\Core\Customer\Application\Resolver\CreateCustomerResolver'

    update:
      class: 'ApiPlatform\Metadata\GraphQl\Mutation'
      name: 'updateCustomer'
      resolver: 'App\Core\Customer\Application\Resolver\UpdateCustomerResolver'

    delete:
      class: 'ApiPlatform\Metadata\GraphQl\DeleteMutation'
      name: 'deleteCustomer'
```

### Define Filters

In `config/services.yaml`:

```yaml
services:
  app.customer.orm.order_filter:
    parent: 'api_platform.doctrine.orm.order_filter'
    arguments: [{ 'ulid': 'desc', 'createdAt': 'desc', 'email': 'asc' }]
    tags:
      - { name: 'api_platform.filter', id: 'customer.orm.order' }

  app.customer.orm.search_filter.inner:
    parent: 'api_platform.doctrine.orm.search_filter'
    arguments: [{ email: 'exact', initials: 'exact' }]

  # Refuses text that PostgreSQL cannot store and escapes LIKE wildcards
  app.customer.orm.search_filter:
    class: App\Shared\Infrastructure\Filter\TextSearchFilter
    arguments:
      $inner: '@app.customer.orm.search_filter.inner'
      $escapeWildcards: false
    tags:
      - { name: 'api_platform.filter', id: 'customer.orm.search' }

  app.customer.orm.boolean_filter:
    parent: 'api_platform.doctrine.orm.boolean_filter'
    arguments: [{ 'confirmed': ~ }]
    tags:
      - { name: 'api_platform.filter', id: 'customer.orm.boolean' }
```

## Step 4: Register Resource Directory

Update `config/packages/api_platform.yaml`:

```yaml
api_platform:
  title: 'VilnaCRM Core Service'
  version: '1.0.0'

  mapping:
    paths:
      - '%kernel.project_dir%/config/api_platform'
      - '%kernel.project_dir%/src/Core/Customer/Domain/Entity' # Add this line
      - '%kernel.project_dir%/src/Internal/Health/Domain/Entity'

  patch_formats:
    json: ['application/merge-patch+json']

  formats:
    jsonld: ['application/ld+json']
    json: ['application/json']
    html: ['text/html']

  docs_formats:
    jsonld: ['application/ld+json']
    jsonopenapi: ['application/vnd.openapi+json']
    html: ['text/html']
```

## Step 5: Write and Apply the Migration

### Write the Migration

Create `migrations/Version{YYYYMMDDHHMMSS}.php` (or run `docker compose exec php bin/console doctrine:migrations:generate`):

```php
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270110000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the orders table.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE orders (
                tenant_id UUID NOT NULL,
                id UUID NOT NULL,
                customer_id UUID NOT NULL,
                number VARCHAR(255) NOT NULL COLLATE "C",
                created_at TIMESTAMP(3) WITH TIME ZONE NOT NULL,
                PRIMARY KEY (tenant_id, id),
                CONSTRAINT fk_orders_customer
                    FOREIGN KEY (tenant_id, customer_id) REFERENCES customers (tenant_id, id)
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_orders_number ON orders (tenant_id, number)');
        $this->addSql('CREATE INDEX idx_orders_customer ON orders (tenant_id, customer_id, id)');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Migrations only add. Write a new migration instead.');
    }
}
```

Write literal SQL. `scripts/check_shard_rules.py` reads it, so do not use `createTable()` or a variable table name.

### List the Table

Add the table to `tests/Citus/tables.json`: `distributed` for a tenant table, `reference` for a table without a tenant.

### Apply and Check

```bash
make cache-clear
make migrations-migrate
make migrations-diff-check
make shard-rules
make citus-guard
```

## Step 6: Verify Entity Creation

### Check API Documentation

Visit: `http://localhost/api/docs`

Verify:

- Customer resource appears
- Operations (GET, POST, PATCH, DELETE) listed
- Schema shows all fields

### Test REST API

```bash
# Create customer
curl -X POST http://localhost/api/customers \
  -H "Authorization: Bearer $(make --silent dev-token)" \
  -H "Content-Type: application/ld+json" \
  -d '{
    "name": "Test Customer",
    "email": "test@example.com",
    "phone": "+1-555-1234",
    "type": "/api/customer_types/01234",
    "status": "/api/customer_statuses/56789",
    "confirmed": false
  }'

# Get collection
curl -H "Authorization: Bearer $(make --silent dev-token)" http://localhost/api/customers

# Get single customer
curl -H "Authorization: Bearer $(make --silent dev-token)" http://localhost/api/customers/{id}
```

### Test GraphQL API

Visit: `http://localhost/api/graphql`

```graphql
mutation CreateCustomer {
  createCustomer(
    input: {
      name: "Test Customer"
      email: "test@example.com"
      phone: "+1-555-1234"
      type: "/api/customer_types/01234"
      status: "/api/customer_statuses/56789"
      confirmed: false
    }
  ) {
    customer {
      id
      name
      email
    }
  }
}
```

## Checklist

Before committing:

- [ ] Entity defined in Domain layer
- [ ] XML mapping created in `config/doctrine/`
- [ ] API Platform resource configured
- [ ] Resource directory registered in `api_platform.yaml`
- [ ] Filters defined if needed
- [ ] Cache cleared
- [ ] Migration written with literal SQL and applied: `make migrations-migrate`
- [ ] Table listed in `tests/Citus/tables.json`
- [ ] Mapping and migrations agree: `make migrations-diff-check`
- [ ] Shard-ready rules hold: `make shard-rules` and `make citus-guard`
- [ ] API documentation verified
- [ ] REST endpoints tested
- [ ] GraphQL operations tested (if applicable)
- [ ] Integration tests written
- [ ] Documentation updated in `docs/design-and-architecture.md`

## Common Mistakes

### ❌ Using Annotations in Entity

```php
// ❌ DON'T DO THIS
#[ORM\Entity]
#[ORM\Table(name: 'customers')]
final class Customer { }
```

Use XML mappings instead.

### ❌ Public Properties

```php
// ❌ DON'T DO THIS
final class Customer {
    public string $name;
}
```

Use private properties with getters.

### ❌ Missing Indexes

```xml
<!-- ❌ Missing unique constraint on email -->
<entity name="App\Core\Customer\Domain\Entity\Customer" table="customers">
    <field name="email" type="string" length="255" />
</entity>
```

Always add appropriate indexes, to the mapping and to the migration.

### ❌ Key Without a Tenant

```xml
<!-- ❌ Unique across all tenants: make shard-rules fails -->
<unique-constraint name="uniq_customers_email" columns="email" />
```

Put `tenant_id` first in every key of a tenant table.

### ❌ Wrong Namespace in XML

```xml
<!-- ❌ Wrong namespace -->
<entity name="App\Customer\Domain\Entity\Customer" table="customers">
```

Ensure namespace matches PHP class.

## Next Steps

After creating the entity:

1. Create repository (see [repository-patterns.md](repository-patterns.md))
2. Write integration tests
3. Update documentation
4. Create load tests if needed
