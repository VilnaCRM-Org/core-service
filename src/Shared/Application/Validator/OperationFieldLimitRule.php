<?php

declare(strict_types=1);

namespace App\Shared\Application\Validator;

use GraphQL\Error\Error;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\FragmentSpreadNode;
use GraphQL\Language\AST\InlineFragmentNode;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\AST\SelectionSetNode;
use GraphQL\Validator\QueryValidationContext;
use GraphQL\Validator\Rules\ValidationRule;

/**
 * Limits how many top-level fields one GraphQL operation runs.
 *
 * The depth and complexity limits hardly see the number of aliased top-level fields, so a single
 * request could write hundreds of rows (#344) or count all customers hundreds of times (#343).
 * The server runs one field per distinct response name, also when it comes from a fragment, so
 * that is what is counted. Each selection that is walked spends the work budget of the validation,
 * so a document with many operations and fragments cannot keep a worker busy.
 */
final class OperationFieldLimitRule extends ValidationRule
{
    /**
     * @param 'mutation'|'query' $operation
     */
    public function __construct(
        private readonly string $operation,
        private readonly string $plural,
        private readonly int $maxFields
    ) {
    }

    /**
     * @return array<string, callable(OperationDefinitionNode): void>
     */
    public function getVisitor(QueryValidationContext $context): array
    {
        return [
            NodeKind::OPERATION_DEFINITION => function (
                OperationDefinitionNode $operation
            ) use ($context): void {
                if ($operation->operation === $this->operation) {
                    $this->checkCount($operation, $context);
                }
            },
        ];
    }

    private function checkCount(
        OperationDefinitionNode $operation,
        QueryValidationContext $context
    ): void {
        $names = [];
        $fragments = [];
        $this->collect($operation->selectionSet, $context, $names, $fragments);
        $count = count($names);
        if ($count > $this->maxFields) {
            $context->reportError(new Error(sprintf(
                'A request can run at most %d %s but has %d.',
                $this->maxFields,
                $this->plural,
                $count
            ), [$operation]));
        }
    }

    /**
     * @param array<string, string> $names
     * @param array<string, string> $fragments
     */
    private function collect(
        SelectionSetNode $selectionSet,
        QueryValidationContext $context,
        array &$names,
        array &$fragments
    ): void {
        $context->spendFragmentWork(count($selectionSet->selections));

        foreach ($selectionSet->selections as $selection) {
            if ($selection instanceof FieldNode) {
                $name = ($selection->alias ?? $selection->name)->value;
                $names[$name] = $name;
            }

            if ($selection instanceof InlineFragmentNode) {
                $this->collect($selection->selectionSet, $context, $names, $fragments);
            }

            if ($selection instanceof FragmentSpreadNode) {
                $this->collectFragment($selection->name->value, $context, $names, $fragments);
            }
        }
    }

    /**
     * @param array<string, string> $names
     * @param array<string, string> $fragments
     */
    private function collectFragment(
        string $name,
        QueryValidationContext $context,
        array &$names,
        array &$fragments
    ): void {
        $fragment = $context->getFragment($name);
        if ($fragment === null || isset($fragments[$name])) {
            return;
        }

        $fragments[$name] = $name;
        $this->collect($fragment->selectionSet, $context, $names, $fragments);
    }
}
