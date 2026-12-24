<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Filter;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use App\Core\Customer\Domain\Entity\Customer;
use App\Shared\Application\Exception\InvalidUlidFilterException;
use App\Shared\Infrastructure\DoctrineType\UlidDbalType;
use App\Shared\Infrastructure\Filter\UlidRangeFilter;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;

final class UlidRangeFilterTest extends QueryBuilderTestCase
{
    private const string ULID = '01JKX8XGHVDZ46MWYMZT94YER4';
    private const string OTHER_ULID = '01JKX8XGHVDZ46MWYMZT94YER5';

    public function testDescribesEveryOperator(): void
    {
        $description = $this->filter()->getDescription(Customer::class);

        $this->assertSame(
            ['ulid[lt]', 'ulid[lte]', 'ulid[gt]', 'ulid[gte]', 'ulid[between]'],
            array_keys($description)
        );
        $this->assertSame([
            'property' => 'ulid',
            'type' => 'string',
            'required' => false,
            'description' => 'Filter on the ulid property using the lt operator',
        ], $description['ulid[lt]']);
    }

    public function testDescribesNothingWithoutProperties(): void
    {
        $this->assertSame([], $this->filter([])->getDescription(Customer::class));
    }

    public function testAppliesEveryOperatorWithItsOwnParameter(): void
    {
        $this->apply(['ulid' => ['gt' => self::ULID, 'lte' => self::OTHER_ULID]]);

        $this->assertQuery(
            'WHERE o.ulid > :ulid_p1 AND o.ulid <= :ulid_p2',
            ['ulid_p1' => self::ULID, 'ulid_p2' => self::OTHER_ULID],
            UlidDbalType::NAME
        );
    }

    public function testUsesTheDenormalizedPropertyName(): void
    {
        $nameConverter = $this->createMock(NameConverterInterface::class);
        $nameConverter->method('denormalize')->willReturnCallback(
            static fn (string $name): string => $name === 'public_id' ? 'ulid' : $name
        );

        $this->apply(['public_id' => ['lt' => self::ULID]], $nameConverter);

        $this->assertQuery(
            'WHERE o.ulid < :ulid_p1',
            ['ulid_p1' => self::ULID],
            UlidDbalType::NAME
        );
    }

    /**
     * @dataProvider otherProperties
     */
    public function testIgnoresOtherProperties(string $property): void
    {
        $this->apply([$property => ['lt' => self::ULID]]);

        $this->assertQuery('');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public function otherProperties(): iterable
    {
        yield 'mapped, but not enabled' => ['email'];
        yield 'enabled, but not mapped' => ['missing'];
    }

    public function testRejectsAValueWithoutAnOperator(): void
    {
        $this->expectException(InvalidUlidFilterException::class);

        $this->apply(['ulid' => self::ULID]);
    }

    /**
     * @param array<string, string|array<string, string>> $filters
     */
    private function apply(
        array $filters,
        ?NameConverterInterface $nameConverter = null
    ): void {
        $this->filter(['ulid' => null, 'missing' => null], $nameConverter)->apply(
            $this->queryBuilder,
            new QueryNameGenerator(),
            Customer::class,
            null,
            ['filters' => $filters]
        );
    }

    /**
     * @param array<string, null> $properties
     */
    private function filter(
        array $properties = ['ulid' => null],
        ?NameConverterInterface $nameConverter = null
    ): UlidRangeFilter {
        $metadata = new ClassMetadata(Customer::class);
        $metadata->mapField(['fieldName' => 'ulid', 'type' => 'string']);
        $metadata->mapField(['fieldName' => 'email', 'type' => 'string']);
        $this->entityManager->method('getClassMetadata')->willReturn($metadata);
        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);

        return new UlidRangeFilter($registry, null, $properties, $nameConverter);
    }
}
