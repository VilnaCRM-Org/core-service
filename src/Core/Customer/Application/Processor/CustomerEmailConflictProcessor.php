<?php

declare(strict_types=1);

namespace App\Core\Customer\Application\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Exception\CustomerEmailAlreadyUsedException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Answers a lost race for an email address like the unique-email validator does.
 *
 * Two requests can pass the validator at the same time. The unique index then
 * refuses the second one, and the client gets the usual 422 response.
 *
 * @implements ProcessorInterface<object, Customer>
 */
final readonly class CustomerEmailConflictProcessor implements ProcessorInterface
{
    private const TRANSLATION_DOMAIN = 'validators';

    /**
     * @param ProcessorInterface<object, Customer> $inner
     */
    public function __construct(
        private ProcessorInterface $inner,
        private TranslatorInterface $translator
    ) {
    }

    /**
     * @param array<string,string> $context
     * @param array<string,string> $uriVariables
     */
    public function process(
        mixed $data,
        Operation $operation,
        array $uriVariables = [],
        array $context = []
    ): Customer {
        try {
            return $this->inner->process($data, $operation, $uriVariables, $context);
        } catch (CustomerEmailAlreadyUsedException) {
            throw new ValidationException(new ConstraintViolationList([
                new ConstraintViolation(
                    $this->translator->trans('email.not.unique', [], self::TRANSLATION_DOMAIN),
                    null,
                    [],
                    $data,
                    'email',
                    $data->email
                ),
            ]));
        }
    }
}
