<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Database;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Entity\CustomerType;
use App\Shared\Infrastructure\Database\DatabaseCleaner;
use App\Tests\Unit\UnitTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\MockObject\MockObject;

final class DatabaseCleanerTest extends UnitTestCase
{
    private EntityManagerInterface&MockObject $entityManager;
    private DatabaseCleaner $cleaner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->cleaner = new DatabaseCleaner($this->entityManager);
    }

    public function testTruncatesTheTablesInOneStatementAndForgetsTheEntities(): void
    {
        $connection = $this->createMock(Connection::class);
        $this->entityManager->method('getConnection')->willReturn($connection);
        $this->entityManager->method('getClassMetadata')->willReturnMap([
            [Customer::class, $this->metadata(Customer::class, 'customers')],
            [CustomerType::class, $this->metadata(CustomerType::class, 'customer_types')],
        ]);

        $connection->expects($this->once())
            ->method('executeStatement')
            ->with('TRUNCATE TABLE customers, customer_types CASCADE');
        $this->entityManager->expects($this->once())->method('clear');

        $this->cleaner->truncate(Customer::class, CustomerType::class);
    }

    public function testDoesNothingWithoutEntities(): void
    {
        $this->entityManager->expects($this->never())->method('getConnection');
        $this->entityManager->expects($this->never())->method('clear');

        $this->cleaner->truncate();
    }

    /**
     * @param class-string $entityClass
     */
    private function metadata(string $entityClass, string $table): ClassMetadata
    {
        $metadata = new ClassMetadata($entityClass);
        $metadata->setPrimaryTable(['name' => $table]);

        return $metadata;
    }
}
