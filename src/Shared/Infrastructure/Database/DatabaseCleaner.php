<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Database;

use Doctrine\ORM\EntityManagerInterface;

final readonly class DatabaseCleaner
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
    }

    /**
     * Empty the tables of the given entities, for every tenant.
     *
     * @param class-string ...$entityClasses
     */
    public function truncate(string ...$entityClasses): void
    {
        if ($entityClasses === []) {
            return;
        }

        $tables = array_map(
            fn (string $entityClass): string => $this->entityManager
                ->getClassMetadata($entityClass)
                ->getTableName(),
            $entityClasses
        );

        $this->entityManager->getConnection()->executeStatement(
            sprintf('TRUNCATE TABLE %s CASCADE', implode(', ', $tables))
        );
        $this->entityManager->clear();
    }
}
