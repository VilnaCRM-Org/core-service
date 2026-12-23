# Entity Modification Guide

## Overview

This guide covers modifying existing entities safely while maintaining backward compatibility and data integrity.

## Adding New Fields

### Step 1: Update Entity Class

Add the new field with appropriate type and default value:

```php
<?php

declare(strict_types=1);

namespace App\Core\Customer\Domain\Entity;

final class Customer
{
    // ... existing fields

    private ?string $company = null;  // New field, nullable for existing data
    private ?string $taxId = null;

    public function __construct(
        string $id,
        string $name,
        string $email,
        // ... existing parameters
        ?string $company = null,        // Add to constructor as optional
        ?string $taxId = null
    ) {
        // ... existing assignments
        $this->company = $company;
        $this->taxId = $taxId;
    }

    public function getCompany(): ?string
    {
        return $this->company;
    }

    public function getTaxId(): ?string
    {
        return $this->taxId;
    }

    public function updateCompany(?string $company): void
    {
        $this->company = $company;
        $this->updatedAt = new \DateTimeImmutable();
    }
}
```

**Key Points**:

- New fields should be nullable (`?type`) to support existing rows
- Add to constructor as optional parameters
- Provide getters and update methods
- Update `updatedAt` timestamp in modifiers

### Step 2: Update XML Mapping

Add field definitions to `config/doctrine/{Entity}.orm.xml`:

```xml
<?xml version="1.0" encoding="UTF-8" ?>
<doctrine-mapping
  xmlns="http://doctrine-project.org/schemas/orm/doctrine-mapping"
  xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
  xsi:schemaLocation="http://doctrine-project.org/schemas/orm/doctrine-mapping
                      https://www.doctrine-project.org/schemas/orm/doctrine-mapping.xsd"
>
    <entity name="App\Core\Customer\Domain\Entity\Customer" table="customers">
        <indexes>
            <!-- Existing indexes -->
            <index name="idx_customers_phone" columns="tenant_id,phone,id" />

            <!-- NEW INDEX (optional) -->
            <index name="idx_customers_company" columns="tenant_id,company,id" />
        </indexes>

        <!-- Existing ids and fields -->

        <!-- NEW FIELDS -->
        <field name="company" type="string" length="255" nullable="true">
            <options><option name="collation">C</option></options>
        </field>
        <field name="taxId" type="string" column="tax_id" length="255" nullable="true">
            <options><option name="collation">C</option></options>
        </field>
    </entity>
</doctrine-mapping>
```

### Step 3: Update API Platform Configuration

Add fields to serialization groups in `config/api_platform/resources/customer.yaml`:

```yaml
App\Core\Customer\Domain\Entity\Customer:
  shortName: Customer

  properties:
    id:
      identifier: true
    name:
      readable: true
      writable: true
    email:
      readable: true
      writable: true
    company: # NEW
      readable: true
      writable: true
    taxId: # NEW
      readable: true
      writable: true
```

### Step 4: Update DTOs and Processors

Update application layer if using DTOs:

**CreateCustomerDto.php**:

```php
final readonly class CreateCustomerDto
{
    public function __construct(
        public string $name,
        public string $email,
        public ?string $company = null,  // NEW
        public ?string $taxId = null,    // NEW
        // ... existing fields
    ) {}
}
```

**UpdateCustomerDto.php**:

```php
final readonly class UpdateCustomerDto
{
    public function __construct(
        public ?string $name = null,
        public ?string $email = null,
        public ?string $company = null,  // NEW
        public ?string $taxId = null,    // NEW
        // ... existing fields
    ) {}
}
```

### Step 5: Write and Apply the Migration

```php
public function up(Schema $schema): void
{
    $this->addSql(
        'ALTER TABLE customers ADD company VARCHAR(255) DEFAULT NULL COLLATE "C", ADD tax_id VARCHAR(255) DEFAULT NULL COLLATE "C"'
    );
    $this->addSql('CREATE INDEX idx_customers_company ON customers (tenant_id, company, id)');
}
```

A nullable column without a default does not rewrite the table, so it is safe on a live table. For an index on a large live table, see [Large Live Tables](postgresql-specifics.md#large-live-tables).

```bash
# Clear cache
make cache-clear

# Apply the migration
make migrations-migrate

# Compare migrations and mapping, then check the shard-ready rules
make migrations-diff-check
make shard-rules
```

## Modifying Existing Fields

### Changing Field Type

**⚠️ WARNING**: Type changes can break existing data. Requires data migration.

#### Safe Type Changes

```php
// ✅ SAFE: string to nullable string
private string $phone;       // Before
private ?string $phone;      // After - needs ALTER COLUMN phone DROP NOT NULL

// ✅ SAFE: Adding default value
private string $status;                    // Before
private string $status = 'pending';       // After (but constructor param must remain required)
```

#### Unsafe Type Changes (Require Migration)

```php
// ❌ UNSAFE: string to int
private string $age;    // Before
private int $age;       // After - REQUIRES DATA MIGRATION

// ❌ UNSAFE: non-nullable to nullable with different semantics
private bool $active;    // Before
private ?bool $active;   // After - existing `false` values may cause issues
```

#### Migration Strategy for Type Changes

**1. Add new field alongside old field**:

```php
private string $oldField;
private int $newField;
```

**2. Add the new column with a migration, then create a data migration script**:

```bash
docker compose exec php bin/console app:migrate:customer-field
```

**3. Migration script example**:

```php
<?php

declare(strict_types=1);

namespace App\Core\Customer\Application\Command;

use App\Core\Customer\Domain\Repository\CustomerStreamRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('app:migrate:customer-field')]
final class MigrateCustomerFieldCommand extends Command
{
    public function __construct(
        private readonly CustomerStreamRepositoryInterface $repository
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Reads the customers of the current tenant page by page
        foreach ($this->repository->findAllIterable() as $customer) {
            // Convert old field to new field
            $customer->setNewField((int) $customer->getOldField());
            $this->repository->save($customer);
        }

        $output->writeln('Migration complete!');

        return Command::SUCCESS;
    }
}
```

**4. Remove the old field from the entity and the mapping after verification.** The column must accept rows without it, so drop its `NOT NULL` first.

### Renaming Fields

**Approach 1: Rename only the PHP property**. The column keeps its name, so no migration is needed:

```xml
<!-- Before -->
<field name="email" type="string" length="255" />

<!-- After -->
<field name="emailAddress" type="string" column="email" length="255" />
```

**Approach 2: Add a new column, copy, stop using the old one**:

```php
// Migration 1: add the new column
$this->addSql('ALTER TABLE customers ADD email_address VARCHAR(255) DEFAULT NULL COLLATE "C"');

// Release: write both columns

// Migration 2: copy the old values
$this->addSql('UPDATE customers SET email_address = email WHERE email_address IS NULL');

// Release: read and write only the new column
```

Do not use `RENAME COLUMN`: the old version of the application still runs during a deployment and would fail.

## Adding Indexes

### Non-Unique Index

Add it to the mapping and to a migration, with the same name and columns:

```xml
<index name="idx_customers_company" columns="tenant_id,company,id" />
```

```php
$this->addSql('CREATE INDEX idx_customers_company ON customers (tenant_id, company, id)');
```

This blocks writes while the index is built. On a large live table use `CREATE INDEX CONCURRENTLY` in a migration of its own. See [Large Live Tables](postgresql-specifics.md#large-live-tables).

### Unique Index

**⚠️ WARNING**: Can fail if duplicate data exists.

**Step 1: Check for duplicates**:

```sql
SELECT tenant_id, phone, COUNT(*)
FROM customers
GROUP BY tenant_id, phone
HAVING COUNT(*) > 1;
```

**Step 2: Clean up duplicates if needed**

**Step 3: Add unique index**:

```xml
<unique-constraints>
    <unique-constraint name="uniq_customers_phone" columns="tenant_id,phone" />
</unique-constraints>
```

```php
$this->addSql('CREATE UNIQUE INDEX uniq_customers_phone ON customers (tenant_id, phone)');
```

```bash
make migrations-migrate
make migrations-diff-check
make shard-rules
```

## Removing Fields

### Soft Removal (Recommended)

**Step 1: Mark field as deprecated**:

```php
/**
 * @deprecated Will be removed in v2.0. Use getNewField() instead.
 */
public function getOldField(): string
{
    return $this->oldField;
}
```

**Step 2: Stop writing to field in new code**

**Step 3: Make the column optional, so rows without the field can be saved**:

```php
$this->addSql('ALTER TABLE customers ALTER COLUMN old_field DROP NOT NULL');
```

**Step 4: After deprecation period, remove from XML mapping**:

```xml
<!-- Remove field mapping -->
<!-- <field name="oldField" type="string" column="old_field" length="255" nullable="true" /> -->
```

**Step 5: Remove from entity class in next major version**

### Hard Removal

**⚠️ BREAKING CHANGE**: Only for major version bumps.

```php
// Remove from entity
// private string $oldField;

// Remove getter/setter methods
```

```xml
<!-- Remove from XML mapping -->
```

**Database**: Migrations only add, because the old version of the application still runs during a deployment. `make migrations-diff-check` reports a column without a mapping, so agree on the clean-up with the reviewers before you remove the mapping.

## Adding Relationships

### Reference to Another Entity

```php
class Customer
{
    // ... existing fields

    private ?CustomerType $secondaryType = null;

    public function assignSecondaryType(CustomerType $type): void
    {
        $this->secondaryType = $type;
        $this->updatedAt = new \DateTime();
    }

    public function getSecondaryType(): ?CustomerType
    {
        return $this->secondaryType;
    }
}
```

```xml
<many-to-one field="secondaryType" target-entity="App\Core\Customer\Domain\Entity\CustomerType" fetch="EAGER">
    <join-column name="secondary_type_id" referenced-column-name="id" on-delete="RESTRICT" />
</many-to-one>
```

```php
$this->addSql('ALTER TABLE customers ADD secondary_type_id UUID DEFAULT NULL');
$this->addSql(<<<'SQL'
    ALTER TABLE customers ADD CONSTRAINT fk_customers_secondary_type
        FOREIGN KEY (secondary_type_id) REFERENCES customer_types (id) ON DELETE RESTRICT
    SQL);
$this->addSql('CREATE INDEX idx_customers_secondary_type_id ON customers (secondary_type_id)');
```

Add the index to the mapping too. A foreign key to another tenant table must contain `tenant_id`. See [Another Tenant Table](postgresql-specifics.md#another-tenant-table).

### Embeddable

```php
final readonly class Address
{
    public function __construct(
        private ?string $street,
        private ?string $city,
        private ?string $country,
        private ?string $postalCode
    ) {}

    // Getters...
}

class Customer
{
    private ?Address $address = null;

    public function updateAddress(Address $address): void
    {
        $this->address = $address;
        $this->updatedAt = new \DateTimeImmutable();
    }
}
```

```xml
<embedded name="address" class="App\Core\Customer\Domain\ValueObject\Address" />
```

The migration adds one column for each field, for example `address_street`. See [Embeddables](postgresql-specifics.md#embeddables).

## Testing Field Changes

### Unit Tests

```php
public function testNewFieldCanBeSet(): void
{
    $customer = new Customer(
        id: 'test-id',
        name: 'Test',
        email: 'test@example.com',
        company: 'Test Company'  // NEW
    );

    $this->assertSame('Test Company', $customer->getCompany());
}

public function testExistingCustomerWithoutNewFieldDoesNotBreak(): void
{
    $customer = new Customer(
        id: 'test-id',
        name: 'Test',
        email: 'test@example.com'
        // company omitted - tests backward compatibility
    );

    $this->assertNull($customer->getCompany());
}
```

### Integration Tests

```php
public function testNewFieldPersistedToDatabase(): void
{
    $customer = $this->createCustomer(company: 'Test Company');

    $this->repository->save($customer);

    // findFresh() goes past the cache; clear() makes Doctrine read the row again
    (new PersistencePurger())->clear(self::getContainer());
    $retrieved = $this->repository->findFresh($customer->getUlid());

    $this->assertNotNull($retrieved);
    $this->assertSame('Test Company', $retrieved->getCompany());
}
```

## Backward Compatibility Checklist

When modifying entities:

- [ ] New fields are nullable or have defaults
- [ ] Constructor parameters for new fields are optional
- [ ] Old code continues to work without new fields
- [ ] API remains backward compatible
- [ ] Migration only adds: the old version of the application still works with the new schema
- [ ] `make migrations-diff-check` and `make shard-rules` pass
- [ ] Tests verify both old and new behavior
- [ ] Data migration plan exists for breaking changes
- [ ] Documentation updated
- [ ] Changelog entry added

## Common Pitfalls

### ❌ Making New Field Required

```php
// ❌ BREAKS EXISTING DATA
public function __construct(
    string $id,
    string $name,
    string $company  // Required, but old data doesn't have it!
) {}
```

### ❌ Changing Type Without Migration

```php
// ❌ BREAKS EXISTING DATA
private string $age = '25';  // Before
private int $age = 25;       // After - string data can't be cast to int
```

### ❌ Adding Unique Constraint Without Checking Duplicates

```xml
<!-- ❌ The migration WILL FAIL if duplicates exist -->
<unique-constraint name="uniq_customers_phone" columns="tenant_id,phone" />
```

### ❌ Removing Field Without Deprecation Period

```php
// ❌ BREAKING CHANGE
// Removed: public function getOldField(): string
```

## Next Steps

After modifying entity:

1. Run all tests: `make all-tests`
2. Run quality checks: `make ci`
3. Update API documentation: `make generate-openapi-spec`
4. Update architecture docs: `docs/design-and-architecture.md`
5. Add changelog entry: `docs/release-notes.md`
