<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Infrastructure\Repository;

use App\Shared\Infrastructure\Factory\UlidFactory;
use App\Shared\Infrastructure\Transformer\UlidTransformer;
use App\Shared\Infrastructure\Validator\UlidValidator;
use App\Tests\Unit\UnitTestCase;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\ConstraintViolationException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\NotNullConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Persisters\Entity\EntityPersister;
use Doctrine\ORM\UnitOfWork;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\MockObject\MockObject;

abstract class OrmRepositoryTestCase extends UnitTestCase
{
    protected EntityManagerInterface&MockObject $entityManager;
    protected ManagerRegistry&MockObject $registry;
    protected EntityPersister&MockObject $persister;
    protected UlidValidator $ulidValidator;
    protected UlidTransformer $ulidTransformer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ulidValidator = new UlidValidator();
        $this->ulidTransformer = new UlidTransformer(new UlidFactory(), $this->ulidValidator);
        $this->persister = $this->createMock(EntityPersister::class);
        $unitOfWork = $this->createMock(UnitOfWork::class);
        $unitOfWork->method('getEntityPersister')->willReturn($this->persister);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->entityManager->method('getUnitOfWork')->willReturn($unitOfWork);
        $this->entityManager->method('getClassMetadata')->willReturnCallback(
            static fn (string $class): ClassMetadata => new ClassMetadata($class)
        );
        $this->registry = $this->createMock(ManagerRegistry::class);
        $this->registry->method('getManagerForClass')->willReturn($this->entityManager);
    }

    protected function expectPersisted(object $entity): void
    {
        $this->entityManager->expects($this->once())->method('persist')->with($entity);
        $this->entityManager->expects($this->once())->method('flush');
    }

    protected function expectRemoved(object $entity): void
    {
        $this->entityManager->expects($this->once())->method('remove')->with($entity);
        $this->entityManager->expects($this->once())->method('flush');
    }

    protected function expectNothingRemoved(): void
    {
        $this->entityManager->expects($this->never())->method('remove');
        $this->entityManager->expects($this->never())->method('flush');
    }

    /**
     * @param array<string, string> $criteria
     */
    protected function expectLookup(array $criteria, ?object $result): void
    {
        $this->persister->expects($this->once())
            ->method('load')
            ->with($criteria)
            ->willReturn($result);
    }

    protected function expectFailedFlush(ConstraintViolationException $exception): void
    {
        $this->entityManager->method('flush')->willThrowException($exception);
        $this->registry->expects($this->once())->method('resetManager');
    }

    protected function foreignKeyViolation(): ForeignKeyConstraintViolationException
    {
        return new ForeignKeyConstraintViolationException($this->driverException(), null);
    }

    protected function notNullViolation(): NotNullConstraintViolationException
    {
        return new NotNullConstraintViolationException($this->driverException(), null);
    }

    protected function uniqueViolation(): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException($this->driverException(), null);
    }

    private function driverException(): AbstractException
    {
        return new class('violated') extends AbstractException {
        };
    }
}
