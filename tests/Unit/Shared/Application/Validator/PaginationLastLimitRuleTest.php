<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Validator;

use App\Shared\Application\Validator\PaginationLastLimitRule;
use App\Tests\Unit\UnitTestCase;
use GraphQL\Error\Error;
use GraphQL\Language\Parser;
use GraphQL\Utils\BuildSchema;
use GraphQL\Validator\DocumentValidator;

final class PaginationLastLimitRuleTest extends UnitTestCase
{
    private const QUERY = 'query Q($n: Int = 5, $m: Int = 31) ';

    public function testRefusesALastAboveTheMaximum(): void
    {
        foreach ($this->documents() as $case => [$document, $variables, $refused]) {
            $errors = DocumentValidator::validate(
                BuildSchema::build('type Query { a(first: Int, last: Int): Int }'),
                Parser::parse($document),
                [new PaginationLastLimitRule(30, $variables)]
            );

            self::assertSame(
                $refused ? ['The argument "last" can be at most 30.'] : [],
                array_map(static fn (Error $error): string => $error->getMessage(), $errors),
                $case
            );
        }
    }

    public function testTheErrorPointsToTheArgument(): void
    {
        $errors = DocumentValidator::validate(
            BuildSchema::build('type Query { a(last: Int): Int }'),
            Parser::parse("{\n  a(last: 31)\n}"),
            [new PaginationLastLimitRule(30, [])]
        );

        self::assertSame(2, $errors[0]->getLocations()[0]->line);
    }

    /**
     * @return iterable<string, array{string, array<string, float|int>, bool}>
     */
    private function documents(): iterable
    {
        $fragment = 'fragment F on Query { a(last: $m) } ';
        yield 'at the maximum' => ['{ a(last: 30) }', [], false];
        yield 'above the maximum' => ['{ a(last: 31) }', [], true];
        yield 'first is limited elsewhere' => ['{ a(first: 31, last: 1) }', [], false];
        yield 'last after first' => ['{ a(first: 1, last: 31) }', [], true];
        yield 'null' => ['{ a(last: null) }', [], false];
        yield 'variable' => [self::QUERY . '{ a(last: $n) }', ['n' => 31], true];
        yield 'variable at the maximum' => [self::QUERY . '{ a(last: $m) }', ['m' => 30], false];
        yield 'variable as a float' => [self::QUERY . '{ a(last: $n) }', ['n' => 31.0], true];
        yield 'default' => [self::QUERY . '{ a(last: $m) }', [], true];
        yield 'default of another variable' => [self::QUERY . '{ a(last: $n) }', [], false];
        yield 'variable without a value' => ['query Q($n: Int) { a(last: $n) }', [], false];
        yield 'default used in a fragment' => [$fragment . self::QUERY . '{ ...F }', [], true];
        yield 'the highest default comes first' => [
            self::QUERY . '{ a(last: $m) } query B($m: Int = 1) { a }',
            [],
            true,
        ];
        yield 'several operations' => [
            'query A($m: Int = 1) { a } ' . self::QUERY . '{ a(last: $m) }',
            [],
            true,
        ];
    }
}
