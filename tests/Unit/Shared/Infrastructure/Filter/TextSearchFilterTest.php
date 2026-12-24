<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use App\Shared\Infrastructure\Filter\TextSearchFilter;
use PHPUnit\Framework\MockObject\MockObject;

final class TextSearchFilterTest extends QueryBuilderTestCase
{
    private FilterInterface&MockObject $inner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inner = $this->createMock(FilterInterface::class);
        $this->inner->method('getDescription')->willReturn(['value' => [], 'other' => []]);
    }

    public function testKeepsTheDescription(): void
    {
        $this->assertSame(
            ['value' => [], 'other' => []],
            (new TextSearchFilter($this->inner, true))->getDescription('Entity')
        );
    }

    /**
     * @dataProvider searches
     *
     * @param array<string, string|bool|list<string>|null> $filters
     * @param array<string, string|bool|list<string>|null> $expected
     */
    public function testPassesLiteralAndStorableText(
        bool $escapeWildcards,
        array $filters,
        array $expected,
        string $condition = ''
    ): void {
        $generator = new QueryNameGenerator();
        $this->inner->expects($this->once())
            ->method('apply')
            ->with(
                $this->queryBuilder,
                $generator,
                'Entity',
                null,
                ['groups' => ['read'], 'filters' => $expected]
            );

        (new TextSearchFilter($this->inner, $escapeWildcards))->apply(
            $this->queryBuilder,
            $generator,
            'Entity',
            null,
            ['groups' => ['read'], 'filters' => $filters]
        );

        $this->assertQuery($condition);
    }

    /**
     * @return iterable<string, array{
     *     0: bool,
     *     1: array<string, string|bool|list<string>|null>,
     *     2: array<string, string|bool|list<string>|null>,
     *     3?: string
     * }>
     */
    public function searches(): iterable
    {
        yield 'wildcards are escaped' => [
            true,
            ['value' => '50%_\\'],
            ['value' => ['50\\%\\_\\\\']],
        ];
        yield 'wildcards are kept for an exact match' => [
            false,
            ['value' => '50%_\\'],
            ['value' => ['50%_\\']],
        ];
        yield 'every value of a list' => [
            true,
            ['value' => ['a%', 'b'], 'other' => 'c_'],
            ['value' => ['a\\%', 'b'], 'other' => ['c\\_']],
        ];
        yield 'other parameters stay' => [
            true,
            ['order' => ['value' => 'a%'], 'value' => null],
            ['order' => ['value' => 'a%'], 'value' => null],
        ];
        yield 'values that are not text stay' => [true, ['value' => true], ['value' => [true]]];
        yield 'an empty list stays' => [true, ['value' => []], ['value' => []]];
        yield 'text with a NUL matches nothing' => [
            false,
            ['value' => "a\0b"],
            ['value' => []],
            'WHERE 1 = 0',
        ];
        yield 'text that is not UTF-8 matches nothing' => [
            false,
            ['value' => "\xFF"],
            ['value' => []],
            'WHERE 1 = 0',
        ];
        yield 'a storable alternative still matches' => [
            false,
            ['value' => ["\xFF", 'a']],
            ['value' => [1 => 'a']],
        ];
    }

    public function testWorksWithoutFilters(): void
    {
        $this->inner->expects($this->once())
            ->method('apply')
            ->with($this->queryBuilder, $this->anything(), 'Entity', null, ['filters' => []]);

        (new TextSearchFilter($this->inner, true))->apply(
            $this->queryBuilder,
            new QueryNameGenerator(),
            'Entity'
        );
    }
}
