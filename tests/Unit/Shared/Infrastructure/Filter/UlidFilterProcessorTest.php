<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Filter;

use App\Shared\Application\Exception\InvalidUlidFilterException;
use App\Shared\Infrastructure\DoctrineType\UlidDbalType;
use App\Shared\Infrastructure\Filter\UlidFilterProcessor;

final class UlidFilterProcessorTest extends QueryBuilderTestCase
{
    private const string ULID = '01JKX8XGHVDZ46MWYMZT94YER4';
    private const string OTHER_ULID = '01JKX8XGHVDZ46MWYMZT94YER5';
    private const string DIGITS_ULID = '01234567890123456789012345';

    /**
     * @dataProvider singleBoundOperators
     */
    public function testAppliesOneBound(string $operator, string $sql): void
    {
        $this->process($operator, ' ' . self::ULID . ' ');

        $this->assertQuery(
            sprintf('WHERE o.ulid %s :bound', $sql),
            ['bound' => self::ULID],
            UlidDbalType::NAME
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function singleBoundOperators(): iterable
    {
        yield 'lt' => ['lt', '<'];
        yield 'lte' => ['lte', '<='];
        yield 'gt' => ['gt', '>'];
        yield 'gte' => ['gte', '>='];
    }

    public function testAppliesARange(): void
    {
        $this->process('between', self::ULID . ' .. ' . self::OTHER_ULID);

        $this->assertQuery(
            'WHERE o.ulid BETWEEN :bound_min AND :bound_max',
            ['bound_min' => self::ULID, 'bound_max' => self::OTHER_ULID],
            UlidDbalType::NAME
        );
    }

    public function testRejectsANumber(): void
    {
        $this->expectException(InvalidUlidFilterException::class);

        $this->process('gt', '-29');
    }

    public function testUsesAUlidThatHasOnlyDigits(): void
    {
        $this->process('gt', self::DIGITS_ULID);

        $this->assertQuery(
            'WHERE o.ulid > :bound',
            ['bound' => self::DIGITS_ULID],
            UlidDbalType::NAME
        );
    }

    /**
     * @dataProvider invalidFilters
     *
     * @param string|int|list<string>|null $value
     */
    public function testRejectsWhatItCannotUnderstand(
        string $operator,
        string|int|array|null $value
    ): void {
        $this->expectException(InvalidUlidFilterException::class);
        $this->expectExceptionMessage(
            'The "ulid" filter needs an operator (lt, lte, gt, gte or between) and a valid ULID.'
        );

        $this->process($operator, $value);
    }

    /**
     * @return iterable<string, array{string, string|int|list<string>|null}>
     */
    public function invalidFilters(): iterable
    {
        yield 'unknown operator' => ['near', self::ULID];
        yield 'unknown operator with a number' => ['near', '0'];
        yield 'missing operator' => ['0', self::ULID];
        yield 'malformed value' => ['lt', 'not-a-ulid'];
        yield 'emoji' => ['lt', '😍'];
        yield 'empty value' => ['lt', ''];
        yield 'nested value' => ['lt', [self::ULID]];
        yield 'integer value' => ['lt', 0];
        yield 'null value' => ['lt', null];
        yield 'range for one bound' => ['lt', self::ULID . '..' . self::OTHER_ULID];
        yield 'one bound for a range' => ['between', self::ULID];
        yield 'number for a range' => ['between', '0'];
        yield 'three bounds' => ['between', self::ULID . '..' . self::ULID . '..' . self::ULID];
        yield 'malformed lower bound' => ['between', 'nope..' . self::ULID];
        yield 'malformed upper bound' => ['between', self::ULID . '..nope'];
    }

    /**
     * @param string|int|list<string>|null $value
     */
    private function process(string $operator, string|int|array|null $value): void
    {
        (new UlidFilterProcessor())->process(
            $this->queryBuilder,
            'o.ulid',
            'bound',
            $operator,
            $value
        );
    }
}
