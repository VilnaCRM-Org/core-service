<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Validator\Executor;

use ApiPlatform\GraphQl\ExecutorInterface;
use App\Shared\Application\Validator\Executor\RequestLimitingExecutor;
use App\Shared\Application\Validator\OperationFieldLimitRule;
use App\Shared\Application\Validator\PaginationLastLimitRule;
use App\Tests\Unit\UnitTestCase;
use GraphQL\Executor\ExecutionResult;
use GraphQL\Type\Schema;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\KnownTypeNames;

final class RequestLimitingExecutorTest extends UnitTestCase
{
    public function testAddsTheRulesToTheDefaultRulesAndPassesEverythingOn(): void
    {
        $schema = new Schema([]);
        $resolver = static fn (): int => 1;
        $result = new ExecutionResult();
        $inner = $this->createMock(ExecutorInterface::class);
        $inner->expects($this->once())->method('executeQuery')->with(
            $schema,
            '{ a }',
            'root',
            'context',
            ['v' => 1],
            'Name',
            $resolver,
            [
                ...DocumentValidator::allRules(),
                new OperationFieldLimitRule('mutation', 'mutations', 5),
                new OperationFieldLimitRule('query', 'queries', 10),
                new PaginationLastLimitRule(30, ['v' => 1]),
            ]
        )->willReturn($result);

        self::assertSame($result, (new RequestLimitingExecutor($inner, 5, 10, 30))->executeQuery(
            $schema,
            '{ a }',
            'root',
            'context',
            ['v' => 1],
            'Name',
            $resolver
        ));
    }

    public function testKeepsTheRulesOfTheCaller(): void
    {
        $rule = new KnownTypeNames();
        $inner = $this->createMock(ExecutorInterface::class);
        $inner->expects($this->once())->method('executeQuery')->with(
            $this->anything(),
            '{ a }',
            null,
            null,
            null,
            null,
            null,
            [
                $rule,
                new OperationFieldLimitRule('mutation', 'mutations', 5),
                new OperationFieldLimitRule('query', 'queries', 10),
                new PaginationLastLimitRule(30, []),
            ]
        )->willReturn(new ExecutionResult());

        (new RequestLimitingExecutor($inner, 5, 10, 30))->executeQuery(
            new Schema([]),
            '{ a }',
            validationRules: [$rule]
        );
    }
}
