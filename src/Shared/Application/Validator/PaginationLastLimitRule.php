<?php

declare(strict_types=1);

namespace App\Shared\Application\Validator;

use GraphQL\Error\Error;
use GraphQL\Language\AST\ArgumentNode;
use GraphQL\Language\AST\IntValueNode;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\AST\VariableDefinitionNode;
use GraphQL\Language\AST\VariableNode;
use GraphQL\Validator\QueryValidationContext;
use GraphQL\Validator\Rules\ValidationRule;

/**
 * Refuses a GraphQL argument `last` above the maximum page size.
 *
 * API Platform limits the number of rows but counts the offset from the requested `last`, so it
 * would answer with rows from the middle of the list.
 */
final class PaginationLastLimitRule extends ValidationRule
{
    /**
     * @param array<string, array|bool|float|int|string|null> $variables
     */
    public function __construct(
        private readonly int $maxItems,
        private readonly array $variables
    ) {
    }

    /**
     * @return array<string, callable(ArgumentNode): void>
     */
    public function getVisitor(QueryValidationContext $context): array
    {
        $defaults = $this->defaults($context);

        return [
            NodeKind::ARGUMENT => function (
                ArgumentNode $argument
            ) use ($context, $defaults): void {
                if ($argument->name->value !== 'last') {
                    return;
                }

                if ($this->requested($argument, $defaults) > $this->maxItems) {
                    $context->reportError(new Error(sprintf(
                        'The argument "last" can be at most %d.',
                        $this->maxItems
                    ), [$argument]));
                }
            },
        ];
    }

    /**
     * @param array<string, int> $defaults
     */
    private function requested(ArgumentNode $argument, array $defaults): ?int
    {
        $value = $argument->value;
        if ($value instanceof VariableNode) {
            $name = $value->name->value;
            $requested = $this->variables[$name] ?? $defaults[$name] ?? null;

            return $requested === null ? null : (int) $requested;
        }

        return $value instanceof IntValueNode ? (int) $value->value : null;
    }

    /**
     * The highest default of each variable, because operations can use the same name.
     *
     * @return array<string, int>
     */
    private function defaults(QueryValidationContext $context): array
    {
        $defaults = [];
        foreach ($this->variableDefinitions($context) as $variable) {
            $default = $variable->defaultValue;
            if ($default instanceof IntValueNode) {
                $name = $variable->variable->name->value;
                $defaults[$name] = max((int) $default->value, $defaults[$name] ?? PHP_INT_MIN);
            }
        }

        return $defaults;
    }

    /**
     * @return iterable<VariableDefinitionNode>
     */
    private function variableDefinitions(QueryValidationContext $context): iterable
    {
        foreach ($context->getDocument()->definitions as $definition) {
            if ($definition instanceof OperationDefinitionNode) {
                yield from $definition->variableDefinitions;
            }
        }
    }
}
