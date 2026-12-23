<?php

declare(strict_types=1);

namespace App\Core\Customer\Application\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Domain\Repository\StatusRepositoryInterface;
use App\Core\Customer\Domain\Repository\TypeRepositoryInterface;

/**
 * Deletes a customer type or status, unless a customer still uses it.
 *
 * @implements ProcessorInterface<CustomerStatus|CustomerType, null>
 */
final readonly class CustomerReferenceDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private StatusRepositoryInterface $statusRepository,
        private TypeRepositoryInterface $typeRepository
    ) {
    }

    /**
     * @param CustomerStatus|CustomerType $data
     * @param array<string,string> $context
     * @param array<string,string> $uriVariables
     */
    public function process(
        mixed $data,
        Operation $operation,
        array $uriVariables = [],
        array $context = []
    ): null {
        $data instanceof CustomerType
            ? $this->typeRepository->delete($data)
            : $this->statusRepository->delete($data);

        return null;
    }
}
