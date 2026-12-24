<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use App\Shared\Infrastructure\Filter\StorableDateFilter;
use PHPUnit\Framework\MockObject\MockObject;

final class StorableDateFilterTest extends QueryBuilderTestCase
{
    private const EARLIEST = '0001-01-02T00:00:00+00:00';
    private const LATEST = '9999-12-30T23:59:59+00:00';
    private const DESCRIPTION = [
        'createdAt[before]' => ['property' => 'createdAt'],
        'createdAt[after]' => ['property' => 'createdAt'],
    ];

    private FilterInterface&MockObject $inner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inner = $this->createMock(FilterInterface::class);
        $this->inner->method('getDescription')->willReturn(self::DESCRIPTION);
    }

    public function testKeepsTheDescription(): void
    {
        $this->assertSame(
            self::DESCRIPTION,
            (new StorableDateFilter($this->inner))->getDescription('Entity')
        );
    }

    /**
     * @dataProvider limits
     *
     * @param array<string, string|list<string>|null>|string $limits
     * @param array<string, string|list<string>|null>|string $expected
     */
    public function testKeepsLimitsInTheStorableRange(
        array|string $limits,
        array|string $expected
    ): void {
        $generator = new QueryNameGenerator();
        $other = ['updatedAt' => ['after' => '0000-00-00']];
        $this->inner->expects($this->once())
            ->method('apply')
            ->with(
                $this->queryBuilder,
                $generator,
                'Entity',
                null,
                ['groups' => ['read'], 'filters' => [...$other, 'createdAt' => $expected]]
            );

        (new StorableDateFilter($this->inner))->apply(
            $this->queryBuilder,
            $generator,
            'Entity',
            null,
            ['groups' => ['read'], 'filters' => [...$other, 'createdAt' => $limits]]
        );
    }

    /**
     * @return iterable<string, array{
     *     array<string, string|list<string>|null>|string,
     *     array<string, string|list<string>|null>|string
     * }>
     */
    public function limits(): iterable
    {
        yield 'normal dates stay' => [
            ['before' => '2026-01-01', 'after' => 'yesterday'],
            ['before' => '2026-01-01', 'after' => 'yesterday'],
        ];
        yield 'the outermost dates stay' => [
            ['after' => '0001-01-02 00:00:00 UTC', 'before' => '9999-12-30 23:59:59 UTC'],
            ['after' => '0001-01-02 00:00:00 UTC', 'before' => '9999-12-30 23:59:59 UTC'],
        ];
        yield 'too early' => [['before' => '-9999-01-01'], ['before' => self::EARLIEST]];
        yield 'zero date' => [
            ['before' => '2026-01-01', 'after' => '0000-00-00'],
            ['before' => '2026-01-01', 'after' => self::EARLIEST],
        ];
        yield 'too late' => [['after' => '@99999999999999'], ['after' => self::LATEST]];
        yield 'not a date' => [['after' => 'junk'], ['after' => 'junk']];
        yield 'not text' => [['after' => ['x'], 'before' => null], ['after' => ['x'], 'before' => null]];
        yield 'no operator' => ['-9999-01-01', '-9999-01-01'];
    }

    public function testWorksWithoutFilters(): void
    {
        $this->inner->expects($this->once())
            ->method('apply')
            ->with($this->queryBuilder, $this->anything(), 'Entity', null, ['filters' => []]);

        (new StorableDateFilter($this->inner))->apply(
            $this->queryBuilder,
            new QueryNameGenerator(),
            'Entity'
        );
    }
}
