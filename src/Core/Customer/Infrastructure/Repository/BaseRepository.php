<?php

declare(strict_types=1);

namespace App\Core\Customer\Infrastructure\Repository;

use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\Transformer\UlidTransformer;
use App\Shared\Infrastructure\Validator\UlidValidator;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\ConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;
use Throwable;

/**
 * @template T of object
 *
 * @extends ServiceEntityRepository<T>
 */
abstract class BaseRepository extends ServiceEntityRepository
{
    /**
     * @param class-string<T> $entityClass
     */
    public function __construct(
        private readonly ManagerRegistry $registry,
        string $entityClass,
        private readonly UlidValidator $ulidValidator,
        private readonly UlidTransformer $ulidTransformer
    ) {
        parent::__construct($registry, $entityClass);
    }

    /**
     * Find one entity by its ULID. An id that is not a ULID matches nothing.
     *
     * @return T|null
     */
    public function find(
        mixed $id,
        LockMode|int|null $lockMode = null,
        ?int $lockVersion = null
    ): ?object {
        if (! $this->ulidValidator->isValid($id)) {
            return null;
        }

        return parent::find(
            $this->identifier($this->ulidTransformer->toPhpValue($id)),
            $this->lockMode($lockMode),
            $lockVersion
        );
    }

    /**
     * Persist and flush an entity.
     *
     * @param T $entity
     */
    public function save(object $entity): void
    {
        $this->getEntityManager()->persist($entity);
        $this->flush();
    }

    /**
     * Remove and flush an entity.
     *
     * @param T $entity
     */
    public function delete(object $entity): void
    {
        $this->getEntityManager()->remove($entity);
        $this->flush();
    }

    /**
     * Find one by arbitrary criteria.
     *
     * @param array<string, string> $criteria
     *
     * @return T|null
     */
    public function findOneByCriteria(array $criteria): ?object
    {
        return $this->findOneBy($criteria);
    }

    /**
     * @return array<string, object>
     */
    abstract protected function identifier(Ulid $ulid): array;

    abstract protected function constraintException(
        ConstraintViolationException $exception
    ): Throwable;

    /**
     * The domain interfaces use the plain numbers of the Doctrine lock modes.
     */
    private function lockMode(LockMode|int|null $lockMode): LockMode
    {
        return match ($lockMode) {
            null, 0 => LockMode::NONE,
            1 => LockMode::OPTIMISTIC,
            2 => LockMode::PESSIMISTIC_READ,
            4 => LockMode::PESSIMISTIC_WRITE,
            default => $lockMode,
        };
    }

    /**
     * A failed flush closes the entity manager, so it is replaced before the
     * error is reported: the rest of the request can still use the database.
     */
    private function flush(): void
    {
        try {
            $this->getEntityManager()->flush();
        } catch (ConstraintViolationException $exception) {
            $this->registry->resetManager();

            throw $this->constraintException($exception);
        }
    }
}
