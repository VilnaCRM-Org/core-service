<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Infrastructure\Repository;

use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Domain\Exception\CustomerReferenceInUseException;
use App\Core\Customer\Domain\Exception\CustomerReferenceValueAlreadyUsedException;
use App\Core\Customer\Infrastructure\Repository\OrmTypeRepository;
use App\Shared\Domain\ValueObject\Ulid;
use Doctrine\DBAL\Exception\NotNullConstraintViolationException;
use Doctrine\DBAL\LockMode;

final class OrmTypeRepositoryTest extends OrmRepositoryTestCase
{
    private const string ULID = '01JKX8XGHVDZ46MWYMZT94YER4';

    private OrmTypeRepository $repository;
    private CustomerType $type;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new OrmTypeRepository(
            $this->registry,
            $this->ulidValidator,
            $this->ulidTransformer
        );
        $this->type = new CustomerType('active', new Ulid(self::ULID));
    }

    public function testSave(): void
    {
        $this->expectPersisted($this->type);

        $this->repository->save($this->type);
    }

    public function testDelete(): void
    {
        $this->expectRemoved($this->type);

        $this->repository->delete($this->type);
    }

    public function testFindUsesTheUlidOnly(): void
    {
        $this->entityManager->expects($this->once())
            ->method('find')
            ->with(
                CustomerType::class,
                ['ulid' => new Ulid(self::ULID)],
                LockMode::PESSIMISTIC_WRITE,
                7
            )
            ->willReturn($this->type);

        $this->assertSame(
            $this->type,
            $this->repository->find(self::ULID, LockMode::PESSIMISTIC_WRITE, 7)
        );
    }

    public function testFindIgnoresAnIdThatIsNotAUlid(): void
    {
        $this->entityManager->expects($this->never())->method('find');

        $this->assertNull($this->repository->find('junk'));
    }

    public function testDeleteByValue(): void
    {
        $this->expectLookup(['value' => 'active'], $this->type);
        $this->expectRemoved($this->type);

        $this->repository->deleteByValue('active');
    }

    public function testDeleteByUnknownValue(): void
    {
        $this->expectLookup(['value' => 'unknown'], null);
        $this->expectNothingRemoved();

        $this->repository->deleteByValue('unknown');
    }

    public function testDeleteReportsATypeThatIsInUse(): void
    {
        $this->expectFailedFlush($this->foreignKeyViolation());

        $this->expectException(CustomerReferenceInUseException::class);
        $this->expectExceptionMessage('The resource is still used by at least one customer.');

        $this->repository->delete($this->type);
    }

    public function testSaveReportsAValueThatIsTaken(): void
    {
        $this->expectFailedFlush($this->uniqueViolation());

        $this->expectException(CustomerReferenceValueAlreadyUsedException::class);
        $this->expectExceptionMessage(
            'Another customer type or status already uses this value.'
        );

        $this->repository->save($this->type);
    }

    public function testKeepsAnotherConstraintViolation(): void
    {
        $this->expectFailedFlush($this->notNullViolation());

        $this->expectException(NotNullConstraintViolationException::class);

        $this->repository->save($this->type);
    }
}
