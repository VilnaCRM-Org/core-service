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
 * Limits how many mutations one GraphQL operation runs.
 *
 * The depth and complexity limits do not see the number of aliased top-level fields, so a single
 * request could write hundreds of rows (#344). The server runs one mutation per distinct
 * response name, also when it comes from a fragment, so that is what is counted.
 */
final class MutationFieldLimitRule extends ValidationRule
{
    public function __construct(private readonly int $maxFields)
    {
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
                if ($operation->operation !== 'mutation') {
                    return;
                }

                $names = [];
                $fragments = [];
                $this->collect($operation->selectionSet, $context, $names, $fragments);
                $count = count(array_unique($names));
                if ($count > $this->maxFields) {
                    $context->reportError(new Error(sprintf(
                        'A request can run at most %d mutations but has %d.',
                        $this->maxFields,
                        $count
                    ), [$operation]));
                }
            },
        ];
    }

    /**
     * @param list<string> $names
     * @param list<string> $fragments
     */
    private function collect(
        SelectionSetNode $selectionSet,
        QueryValidationContext $context,
        array &$names,
        array &$fragments
    ): void {
        foreach ($selectionSet->selections as $selection) {
            if ($selection instanceof FieldNode) {
                $names[] = ($selection->alias ?? $selection->name)->value;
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
     * @param list<string> $names
     * @param list<string> $fragments
     */
    private function collectFragment(
        string $name,
        QueryValidationContext $context,
        array &$names,
        array &$fragments
    ): void {
        $fragment = $context->getFragment($name);
        if ($fragment === null || in_array($name, $fragments, true)) {
            return;
        }

        $fragments[] = $name;
        $this->collect($fragment->selectionSet, $context, $names, $fragments);
    }
}
