<?php

declare(strict_types=1);

namespace App\Shared\Application\Validator;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Checks only the characters. The other constraints of a field check its type.
 */
final class StorableTextValidator extends ConstraintValidator
{
    public function __construct(
        private readonly TranslatorInterface $translator
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof StorableText) {
            throw new UnexpectedTypeException($constraint, StorableText::class);
        }

        if (is_string($value) && str_contains($value, "\0")) {
            $this->context
                ->buildViolation($this->translator->trans('text.nul'))
                ->addViolation();
        }
    }
}
