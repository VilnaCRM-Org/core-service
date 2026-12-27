<?php

declare(strict_types=1);

namespace App\Tests\Behat\CustomerContext\Manager;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Domain\Repository\CustomerRepositoryInterface;
use App\Core\Customer\Domain\Repository\StatusRepositoryInterface;
use App\Core\Customer\Domain\Repository\TypeRepositoryInterface;
use App\Shared\Domain\ValueObject\Ulid;
use RuntimeException;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Throwable;

final readonly class EntityManager
{
    public function __construct(
        private CustomerRepositoryInterface $customerRepository,
        private StatusRepositoryInterface $statusRepository,
        private TypeRepositoryInterface $typeRepository,
        private TagAwareCacheInterface $customerCache
    ) {
    }

    public function saveCustomer(Customer $customer): void
    {
        $this->customerRepository->save($customer);
        $this->invalidateCustomerCache();
    }

    /**
     * Steps may name the same type twice. The second one updates the first.
     * It fails when another one has the value, because values are unique.
     */
    public function saveType(CustomerType $type): CustomerType
    {
        $existing = $this->typeRepository->find($type->getUlid());
        $existing?->setValue($type->getValue());
        $saved = $existing ?? $type;
        $this->typeRepository->save($saved);

        return $saved;
    }

    /**
     * For a customer whose step names only the value, so the id does not matter.
     */
    public function findOrSaveType(CustomerType $type): CustomerType
    {
        return $this->typeRepository->findOneByCriteria(['value' => $type->getValue()])
            ?? $this->saveType($type);
    }

    /**
     * Steps may name the same status twice. The second one updates the first.
     * It fails when another one has the value, because values are unique.
     */
    public function saveStatus(CustomerStatus $status): CustomerStatus
    {
        $existing = $this->statusRepository->find($status->getUlid());
        $existing?->setValue($status->getValue());
        $saved = $existing ?? $status;
        $this->statusRepository->save($saved);

        return $saved;
    }

    /**
     * For a customer whose step names only the value, so the id does not matter.
     */
    public function findOrSaveStatus(CustomerStatus $status): CustomerStatus
    {
        return $this->statusRepository->findOneByCriteria(['value' => $status->getValue()])
            ?? $this->saveStatus($status);
    }

    public function findType(Ulid $id): ?CustomerType
    {
        return $this->typeRepository->find($id);
    }

    public function findStatus(Ulid $id): ?CustomerStatus
    {
        return $this->statusRepository->find($id);
    }

    public function findCustomer(mixed $id): ?Customer
    {
        return $this->customerRepository->find($id);
    }

    public function deleteCustomer(Customer $customer): void
    {
        $this->customerRepository->delete($customer);
        $this->invalidateCustomerCache();
    }

    public function deleteCustomerByEmail(string $email): void
    {
        $this->customerRepository->deleteByEmail($email);
        $this->invalidateCustomerCache();
    }

    public function deleteType(CustomerType $type): void
    {
        $this->typeRepository->delete($type);
    }

    public function deleteStatus(CustomerStatus $status): void
    {
        $this->statusRepository->delete($status);
    }

    public function deleteTypeByValue(string $value): void
    {
        $this->typeRepository->deleteByValue($value);
    }

    public function deleteStatusByValue(string $value): void
    {
        $this->statusRepository->deleteByValue($value);
    }

    /**
     * Direct Behat fixture writes bypass the normal event-driven cache invalidation path.
     */
    private function invalidateCustomerCache(): void
    {
        try {
            if (! $this->customerCache->invalidateTags(['customer'])) {
                throw new RuntimeException('Failed to invalidate customer cache.');
            }
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'Failed to invalidate customer cache: ' . $exception->getMessage(),
                0,
                $exception
            );
        }
    }
}
