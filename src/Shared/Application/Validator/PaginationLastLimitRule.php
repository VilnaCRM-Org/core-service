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
        return [
            NodeKind::ARGUMENT => function (ArgumentNode $argument) use ($context): void {
                if ($argument->name->value !== 'last') {
                    return;
                }

                if ($this->requested($argument, $context) > $this->maxItems) {
                    $context->reportError(new Error(sprintf(
                        'The argument "last" can be at most %d.',
                        $this->maxItems
                    ), [$argument]));
                }
            },
        ];
    }

    private function requested(ArgumentNode $argument, QueryValidationContext $context): ?int
    {
        $value = $argument->value;
        if ($value instanceof VariableNode) {
            $name = $value->name->value;
            $requested = $this->variables[$name] ?? $this->defaultOf($name, $context);

            return $requested === null ? null : (int) $requested;
        }

        return $value instanceof IntValueNode ? (int) $value->value : null;
    }

    private function defaultOf(string $name, QueryValidationContext $context): ?int
    {
        $defaults = [];
        foreach ($this->variableDefinitions($context) as $variable) {
            $default = $variable->defaultValue;
            if ($variable->variable->name->value === $name && $default instanceof IntValueNode) {
                $defaults[] = (int) $default->value;
            }
        }

        return $defaults === [] ? null : max($defaults);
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
