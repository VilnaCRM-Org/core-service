<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Database;

use Doctrine\DBAL\Connection;

/**
 * Gives the login of the running service its rights on everything that the login of the migrations
 * owns. It takes each right away first, so a repeat ends in the same state, and all in one
 * transaction, so a running service never sees a table without rights.
 */
final readonly class RuntimeRightsGranter
{
    private const NAME_ROLE = "SELECT set_config('core.runtime_role', ?, true)";

    private const GRANT = <<<'SQL'
        DO $rights$
        DECLARE
            login CONSTANT text := current_setting('core.runtime_role');
            entry record;
        BEGIN
            IF login = current_user THEN
                RAISE EXCEPTION '% owns the tables, so it cannot be the runtime login', login;
            END IF;
            FOR entry IN
                SELECT
                    CASE c.relkind WHEN 'S' THEN 'SEQUENCE ' ELSE 'TABLE ' END
                        || c.oid::regclass AS object,
                    CASE
                        WHEN c.relkind = 'S' THEN 'USAGE, SELECT'
                        WHEN c.relname = 'doctrine_migration_versions' THEN 'SELECT'
                        ELSE 'SELECT, INSERT, UPDATE, DELETE'
                    END AS rights
                FROM pg_class c
                JOIN pg_namespace n ON n.oid = c.relnamespace
                JOIN pg_roles r ON r.oid = c.relowner
                WHERE n.nspname = current_schema()
                    AND r.rolname = current_user
                    AND c.relkind IN ('r', 'p', 'v', 'm', 'S')
            LOOP
                EXECUTE format('REVOKE ALL ON %s FROM %I', entry.object, login);
                EXECUTE format('GRANT %s ON %s TO %I', entry.rights, entry.object, login);
            END LOOP;
        END
        $rights$
        SQL;

    public function __construct(private Connection $connection)
    {
    }

    public function grant(string $login): void
    {
        $this->connection->transactional(
            static function (Connection $connection) use ($login): void {
                $connection->executeQuery(self::NAME_ROLE, [$login]);
                $connection->executeStatement(self::GRANT);
            }
        );
    }
}
