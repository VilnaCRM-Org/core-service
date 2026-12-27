<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The messages that a handler has finished, so that a second delivery has no second effect.
 */
final class Version20261225000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the table of processed messages.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE processed_messages (
                tenant_id UUID NOT NULL,
                message_id UUID NOT NULL,
                handler VARCHAR(255) NOT NULL COLLATE "C",
                claim_token UUID NOT NULL,
                claimed_at TIMESTAMP(3) WITH TIME ZONE NOT NULL,
                processed_at TIMESTAMP(3) WITH TIME ZONE DEFAULT NULL,
                PRIMARY KEY (tenant_id, message_id, handler)
            )
            SQL);
        $this->addSql(
            'CREATE INDEX idx_processed_messages_claimed_at ON processed_messages (claimed_at)'
        );
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException(
            'Migrations only add. Write a new migration instead.'
        );
    }
}
