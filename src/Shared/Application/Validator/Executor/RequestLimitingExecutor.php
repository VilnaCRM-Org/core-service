<?php

declare(strict_types=1);

namespace App\Shared\Application\Validator\Executor;

use ApiPlatform\GraphQl\ExecutorInterface;
use App\Shared\Application\Validator\MutationFieldLimitRule;
use App\Shared\Application\Validator\PaginationLastLimitRule;
use GraphQL\Executor\ExecutionResult;
use GraphQL\Type\Schema;
use GraphQL\Validator\DocumentValidator;

/**
 * Adds the limits of mutations and of the page size to the rules of every GraphQL request.
 */
final readonly class RequestLimitingExecutor implements ExecutorInterface
{
    public function __construct(
        private ExecutorInterface $inner,
        private int $maxMutationFields,
        private int $maxPageItems
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function executeQuery(
        Schema $schema,
        $source,
        mixed $rootValue = null,
        mixed $context = null,
        ?array $variableValues = null,
        ?string $operationName = null,
        ?callable $fieldResolver = null,
        ?array $validationRules = null
    ): ExecutionResult {
        return $this->inner->executeQuery(
            $schema,
            $source,
            $rootValue,
            $context,
            $variableValues,
            $operationName,
            $fieldResolver,
            [
                ...($validationRules ?? DocumentValidator::allRules()),
                new MutationFieldLimitRule($this->maxMutationFields),
                new PaginationLastLimitRule($this->maxPageItems, $variableValues ?? []),
            ]
        );
    }
}
