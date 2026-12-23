<?php

declare(strict_types=1);

namespace App\Tests\Citus\Negative;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Breaks the shard-ready rules on purpose. The guard must reject these tables.
 * The two good tables prove that it rejects them for the right reason.
 *
 * @psalm-suppress UnusedClass "make citus-guard-negative" runs it.
 */
final class Version20261223000001 extends AbstractMigration
{
    private const STATEMENTS = [
        'CREATE TABLE good_reference (id UUID PRIMARY KEY)',
        <<<'SQL'
            CREATE TABLE good_tenant_table (
                tenant_id UUID NOT NULL,
                id UUID NOT NULL,
                reference_id UUID NOT NULL REFERENCES good_reference (id),
                PRIMARY KEY (tenant_id, id)
            )
            SQL,
        'CREATE TABLE without_tenant (id UUID PRIMARY KEY)',
        <<<'SQL'
            CREATE TABLE unique_without_tenant (
                tenant_id UUID NOT NULL,
                id UUID NOT NULL,
                email TEXT NOT NULL UNIQUE,
                PRIMARY KEY (tenant_id, id)
            )
            SQL,
        'CREATE TABLE not_listed (id UUID PRIMARY KEY)',
    ];

    public function up(Schema $schema): void
    {
        foreach (self::STATEMENTS as $statement) {
            $this->addSql($statement);
        }
    }
}
