<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Validator;

use App\Shared\Application\Validator\OperationFieldLimitRule;
use App\Tests\Unit\UnitTestCase;
use GraphQL\Error\Error;
use GraphQL\Language\Parser;
use GraphQL\Utils\BuildSchema;
use GraphQL\Validator\DocumentValidator;

final class OperationFieldLimitRuleTest extends UnitTestCase
{
    public function testCountsTheMutationsThatWouldRun(): void
    {
        $schema = BuildSchema::build(
            'type Query { a: Int b: Int c: Int } type Mutation { a: Int b: Int c: Int }'
        );

        foreach ($this->documents() as $case => [$document, $expected]) {
            $errors = DocumentValidator::validate(
                $schema,
                Parser::parse($document),
                [new OperationFieldLimitRule('mutation', 'mutations', 2)]
            );

            self::assertSame($expected, array_map(
                static fn (Error $error): string => $error->getMessage(),
                $errors
            ), $case);
        }
    }

    public function testTheErrorPointsToTheOperation(): void
    {
        $errors = DocumentValidator::validate(
            BuildSchema::build('type Query { a: Int } type Mutation { a: Int }'),
            Parser::parse("query Q { a }\nmutation M { x: a y: a z: a }"),
            [new OperationFieldLimitRule('mutation', 'mutations', 2)]
        );

        self::assertSame(2, $errors[0]->getLocations()[0]->line);
    }

    public function testCountsQueriesBesideMutations(): void
    {
        $messages = array_map(
            static fn (Error $error): string => $error->getMessage(),
            DocumentValidator::validate(
                BuildSchema::build('type Query { a: Int } type Mutation { a: Int }'),
                Parser::parse('query Q { x: a y: a } mutation M { x: a y: a }'),
                [
                    new OperationFieldLimitRule('query', 'queries', 1),
                    new OperationFieldLimitRule('mutation', 'mutations', 2),
                ]
            )
        );

        self::assertSame(['A request can run at most 1 queries but has 2.'], $messages);
    }

    public function testManyFragmentsInManyOperationsEndTheValidation(): void
    {
        $document = <<<'GRAPHQL'
            fragment A on Query { ...B a }
            fragment B on Query { a ... { b a } }
            query P { a ...A }
            query Q { ...A b }
            query R { ...A b }
            GRAPHQL;

        $aborted = ['Fragment work limit reached. Validation aborted.'];

        foreach ([24 => [], 23 => $aborted] as $budget => $expected) {
            $errors = DocumentValidator::validate(
                BuildSchema::build('type Query { a: Int b: Int }'),
                Parser::parse($document),
                [new OperationFieldLimitRule('query', 'queries', 2)],
                null,
                ['maxFragmentWork' => $budget]
            );

            self::assertSame($expected, array_map(
                static fn (Error $error): string => $error->getMessage(),
                $errors
            ));
        }
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    private function documents(): iterable
    {
        $three = ['A request can run at most 2 mutations but has 3.'];
        yield 'at the limit' => ['mutation { a b }', []];
        yield 'over the limit' => ['mutation { a b c }', $three];
        yield 'aliases of one mutation' => ['mutation { x: a y: a z: a }', $three];
        yield 'one response name runs once' => ['mutation { a a a b }', []];
        yield 'inline fragment' => ['mutation { a ... on Mutation { b c } }', $three];
        yield 'fragments' => [
            'mutation { ...F ...G } fragment F on Mutation { a b } fragment G on Mutation { c }',
            $three,
        ];
        yield 'nested fragment' => [
            'mutation { a ...F } fragment F on Mutation { b ...G } fragment G on Mutation { c }',
            $three,
        ];
        yield 'fields after a repeated fragment' => [
            'mutation { ...F ...F b c } fragment F on Mutation { a }',
            $three,
        ];
        yield 'fields after an unknown fragment' => ['mutation { ...Missing a b c }', $three];
        yield 'fragment that contains itself' => [
            'mutation { a ...F } fragment F on Mutation { b ...F }',
            [],
        ];
        yield 'each operation on its own' => ['mutation A { a b } mutation B { b c }', []];
        yield 'queries have their own limits' => ['query { a b c }', []];
    }
}
