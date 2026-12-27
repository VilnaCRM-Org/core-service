<?php

declare(strict_types=1);

namespace App\Core\Customer\Infrastructure\Repository;

use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Exception\CustomerReferenceInUseException;
use App\Core\Customer\Domain\Exception\CustomerReferenceValueAlreadyUsedException;
use App\Core\Customer\Domain\Repository\StatusRepositoryInterface;
use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\Transformer\UlidTransformer;
use App\Shared\Infrastructure\Validator\UlidValidator;
use Doctrine\DBAL\Exception\ConstraintViolationException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;
use Throwable;

/**
 * @extends BaseRepository<CustomerStatus>
 */
final class OrmStatusRepository extends BaseRepository implements
    StatusRepositoryInterface
{
    public function __construct(
        ManagerRegistry $registry,
        UlidValidator $ulidValidator,
        UlidTransformer $ulidTransformer
    ) {
        parent::__construct(
            $registry,
            CustomerStatus::class,
            $ulidValidator,
            $ulidTransformer
        );
    }

    public function deleteByValue(string $value): void
    {
        $customerStatus = $this->findOneByCriteria(['value' => $value]);

        if (! $customerStatus instanceof CustomerStatus) {
            return;
        }

        $this->delete($customerStatus);
    }

    /**
     * @return array<string, object>
     */
    protected function identifier(Ulid $ulid): array
    {
        return ['ulid' => $ulid];
    }

    protected function constraintException(
        ConstraintViolationException $exception
    ): Throwable {
        if ($exception instanceof UniqueConstraintViolationException) {
            return new CustomerReferenceValueAlreadyUsedException();
        }

        return $exception instanceof ForeignKeyConstraintViolationException
            ? new CustomerReferenceInUseException()
            : $exception;
    }
}
