<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Filter;

use App\Core\Customer\Domain\Entity\CustomerType;
use App\Tests\Unit\UnitTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Gives a real query builder, so a test compares the DQL that is built.
 */
abstract class QueryBuilderTestCase extends UnitTestCase
{
    protected EntityManagerInterface&MockObject $entityManager;
    protected QueryBuilder $queryBuilder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->queryBuilder = (new QueryBuilder($this->entityManager))
            ->select('o')
            ->from(CustomerType::class, 'o');
    }

    /**
     * @param array<string, string> $parameters
     */
    protected function assertQuery(
        string $condition,
        array $parameters = [],
        ?string $type = null
    ): void {
        $this->assertSame(
            rtrim(sprintf('SELECT o FROM %s o %s', CustomerType::class, $condition)),
            $this->queryBuilder->getDQL()
        );

        $actual = [];
        foreach ($this->queryBuilder->getParameters() as $parameter) {
            $actual[$parameter->getName()] = (string) $parameter->getValue();
            $this->assertSame($type, $parameter->getType());
        }

        $this->assertSame($parameters, $actual);
    }
}
