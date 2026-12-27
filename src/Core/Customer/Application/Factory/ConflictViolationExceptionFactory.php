<?php

declare(strict_types=1);

namespace App\Core\Customer\Application\Factory;

use ApiPlatform\Validator\Exception\ValidationException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Reports a write that a unique index refused like a failed validator does.
 */
final readonly class ConflictViolationExceptionFactory
{
    private const TRANSLATION_DOMAIN = 'validators';

    public function __construct(
        private TranslatorInterface $translator
    ) {
    }

    public function create(
        object $data,
        string $propertyPath,
        ?string $invalidValue,
        string $messageKey
    ): ValidationException {
        return new ValidationException(new ConstraintViolationList([
            new ConstraintViolation(
                $this->translator->trans($messageKey, [], self::TRANSLATION_DOMAIN),
                null,
                [],
                $data,
                $propertyPath,
                $invalidValue
            ),
        ]));
    }
}
