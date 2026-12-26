<?php

declare(strict_types=1);

namespace App\Core\Customer\Infrastructure\Repository;

use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Domain\Exception\CustomerReferenceInUseException;
use App\Core\Customer\Domain\Exception\CustomerReferenceValueAlreadyUsedException;
use App\Core\Customer\Domain\Repository\TypeRepositoryInterface;
use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\Transformer\UlidTransformer;
use App\Shared\Infrastructure\Validator\UlidValidator;
use Doctrine\DBAL\Exception\ConstraintViolationException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;
use Throwable;

/**
 * @extends BaseRepository<CustomerType>
 */
final class OrmTypeRepository extends BaseRepository implements
    TypeRepositoryInterface
{
    public function __construct(
        ManagerRegistry $registry,
        UlidValidator $ulidValidator,
        UlidTransformer $ulidTransformer
    ) {
        parent::__construct(
            $registry,
            CustomerType::class,
            $ulidValidator,
            $ulidTransformer
        );
    }

    public function deleteByValue(string $value): void
    {
        $customerType = $this->findOneByCriteria(['value' => $value]);

        if (! $customerType instanceof CustomerType) {
            return;
        }

        $this->delete($customerType);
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
