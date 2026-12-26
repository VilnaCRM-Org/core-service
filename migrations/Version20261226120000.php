<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Makes the value of a customer type and of a customer status unique. The
 * column uses the "C" collation, so only equal bytes are a duplicate.
 *
 * It fails while a table holds duplicates; see docs/database.md.
 */
final class Version20261226120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Make the values of customer types and statuses unique.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX uniq_customer_types_value ON customer_types (value)');
        $this->addSql(
            'CREATE UNIQUE INDEX uniq_customer_statuses_value ON customer_statuses (value)'
        );
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException(
            'Migrations only add. Write a new migration instead.'
        );
    }
}
