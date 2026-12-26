<?php

declare(strict_types=1);

namespace App\Core\Customer\Application\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Core\Customer\Application\Factory\ConflictViolationExceptionFactory;
use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Domain\Exception\CustomerReferenceValueAlreadyUsedException;

/**
 * Answers a taken value of a customer type or status with a 422.
 *
 * No validator looks the value up first: the unique index alone decides, so two
 * requests cannot both win.
 *
 * @implements ProcessorInterface<object, CustomerType|CustomerStatus>
 */
final readonly class CustomerReferenceValueConflictProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<object, CustomerType|CustomerStatus> $inner
     */
    public function __construct(
        private ProcessorInterface $inner,
        private ConflictViolationExceptionFactory $exceptionFactory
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
    ): CustomerType|CustomerStatus {
        try {
            return $this->inner->process($data, $operation, $uriVariables, $context);
        } catch (CustomerReferenceValueAlreadyUsedException) {
            throw $this->exceptionFactory->create(
                $data,
                'value',
                $data->value,
                'value.not.unique'
            );
        }
    }
}
