<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Infrastructure\Repository;

use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Exception\CustomerReferenceInUseException;
use App\Core\Customer\Domain\Exception\CustomerReferenceValueAlreadyUsedException;
use App\Core\Customer\Infrastructure\Repository\OrmStatusRepository;
use App\Shared\Domain\ValueObject\Ulid;
use Doctrine\DBAL\Exception\NotNullConstraintViolationException;
use Doctrine\DBAL\LockMode;

final class OrmStatusRepositoryTest extends OrmRepositoryTestCase
{
    private const string ULID = '01JKX8XGHVDZ46MWYMZT94YER4';

    private OrmStatusRepository $repository;
    private CustomerStatus $status;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new OrmStatusRepository(
            $this->registry,
            $this->ulidValidator,
            $this->ulidTransformer
        );
        $this->status = new CustomerStatus('active', new Ulid(self::ULID));
    }

    public function testSave(): void
    {
        $this->expectPersisted($this->status);

        $this->repository->save($this->status);
    }

    public function testDelete(): void
    {
        $this->expectRemoved($this->status);

        $this->repository->delete($this->status);
    }

    public function testFindUsesTheUlidOnly(): void
    {
        $this->entityManager->expects($this->once())
            ->method('find')
            ->with(
                CustomerStatus::class,
                ['ulid' => new Ulid(self::ULID)],
                LockMode::PESSIMISTIC_WRITE,
                7
            )
            ->willReturn($this->status);

        $this->assertSame(
            $this->status,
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
        $this->expectLookup(['value' => 'active'], $this->status);
        $this->expectRemoved($this->status);

        $this->repository->deleteByValue('active');
    }

    public function testDeleteByUnknownValue(): void
    {
        $this->expectLookup(['value' => 'unknown'], null);
        $this->expectNothingRemoved();

        $this->repository->deleteByValue('unknown');
    }

    public function testDeleteReportsAStatusThatIsInUse(): void
    {
        $this->expectFailedFlush($this->foreignKeyViolation());

        $this->expectException(CustomerReferenceInUseException::class);
        $this->expectExceptionMessage('The resource is still used by at least one customer.');

        $this->repository->delete($this->status);
    }

    public function testSaveReportsAValueThatIsTaken(): void
    {
        $this->expectFailedFlush($this->uniqueViolation());

        $this->expectException(CustomerReferenceValueAlreadyUsedException::class);
        $this->expectExceptionMessage(
            'Another customer type or status already uses this value.'
        );

        $this->repository->save($this->status);
    }

    public function testKeepsAnotherConstraintViolation(): void
    {
        $this->expectFailedFlush($this->notNullViolation());

        $this->expectException(NotNullConstraintViolationException::class);

        $this->repository->save($this->status);
    }

    public function testFindOneByCriteria(): void
    {
        $this->expectLookup(['value' => 'active'], $this->status);

        $this->assertSame(
            $this->status,
            $this->repository->findOneByCriteria(['value' => 'active'])
        );
    }
}
