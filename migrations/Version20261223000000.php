<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * First schema. It follows docs/shard-ready-rules.md: the customers table has
 * tenant_id in every key, and the two reference tables have no tenant at all.
 */
final class Version20261223000000 extends AbstractMigration
{
    private const REFERENCE_TABLES = [
        <<<'SQL'
            CREATE TABLE customer_statuses (
                id UUID NOT NULL,
                value VARCHAR(255) NOT NULL COLLATE "C",
                PRIMARY KEY (id)
            )
            SQL,
        'CREATE INDEX idx_customer_statuses_value ON customer_statuses (value, id)',
        <<<'SQL'
            CREATE TABLE customer_types (
                id UUID NOT NULL,
                value VARCHAR(255) NOT NULL COLLATE "C",
                PRIMARY KEY (id)
            )
            SQL,
        'CREATE INDEX idx_customer_types_value ON customer_types (value, id)',
    ];

    private const CUSTOMERS = [
        <<<'SQL'
            CREATE TABLE customers (
                tenant_id UUID NOT NULL,
                id UUID NOT NULL,
                initials VARCHAR(255) NOT NULL COLLATE "C",
                email VARCHAR(255) NOT NULL COLLATE "C",
                phone VARCHAR(255) NOT NULL COLLATE "C",
                lead_source VARCHAR(255) NOT NULL COLLATE "C",
                confirmed BOOLEAN NOT NULL,
                status_id UUID NOT NULL,
                type_id UUID NOT NULL,
                created_at TIMESTAMP(3) WITH TIME ZONE NOT NULL,
                updated_at TIMESTAMP(3) WITH TIME ZONE NOT NULL,
                PRIMARY KEY (tenant_id, id),
                CONSTRAINT fk_customers_status
                    FOREIGN KEY (status_id) REFERENCES customer_statuses (id) ON DELETE RESTRICT,
                CONSTRAINT fk_customers_type
                    FOREIGN KEY (type_id) REFERENCES customer_types (id) ON DELETE RESTRICT
            )
            SQL,
        'CREATE UNIQUE INDEX uniq_customers_email ON customers (tenant_id, email)',
        'CREATE INDEX idx_customers_initials ON customers (tenant_id, initials, id)',
        'CREATE INDEX idx_customers_phone ON customers (tenant_id, phone, id)',
        'CREATE INDEX idx_customers_lead_source ON customers (tenant_id, lead_source, id)',
        'CREATE INDEX idx_customers_created_at ON customers (tenant_id, created_at, id)',
        'CREATE INDEX idx_customers_updated_at ON customers (tenant_id, updated_at, id)',
        'CREATE INDEX idx_customers_confirmed ON customers (tenant_id, confirmed, id)',
        'CREATE INDEX idx_customers_status ON customers (tenant_id, status_id, id)',
        'CREATE INDEX idx_customers_type ON customers (tenant_id, type_id, id)',
        'CREATE INDEX idx_customers_status_id ON customers (status_id)',
        'CREATE INDEX idx_customers_type_id ON customers (type_id)',
    ];

    public function getDescription(): string
    {
        return 'Create the customers table and its reference tables.';
    }

    public function up(Schema $schema): void
    {
        foreach ([...self::REFERENCE_TABLES, ...self::CUSTOMERS] as $statement) {
            $this->addSql($statement);
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException(
            'Migrations only add. Write a new migration instead.'
        );
    }
}
