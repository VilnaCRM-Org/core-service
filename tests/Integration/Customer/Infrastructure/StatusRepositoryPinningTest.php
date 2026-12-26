<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer\Infrastructure;

use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Exception\CustomerReferenceValueAlreadyUsedException;

final class StatusRepositoryPinningTest extends PinningTestCase
{
    public function testSaveAndFindRoundTrip(): void
    {
        $this->statuses->save(new CustomerStatus('Second value', $this->ulid(self::SECOND)));
        $this->detachAll();

        $found = $this->statuses->find($this->ulid(self::SECOND));

        self::assertInstanceOf(CustomerStatus::class, $found);
        self::assertSame('Second value', $found->getValue());
        self::assertSame(self::SECOND, $found->getUlid());
        self::assertNull($this->statuses->find($this->ulid(self::THIRD)));
    }

    public function testSavePersistsAChangedValue(): void
    {
        $this->status->setValue('Renamed');
        $this->statuses->save($this->status);
        $this->detachAll();

        self::assertSame('Renamed', $this->statuses->find($this->ulid(self::FIRST))->getValue());
    }

    public function testTwoRowsCannotShareAValue(): void
    {
        $this->expectException(CustomerReferenceValueAlreadyUsedException::class);

        $this->statuses->save(new CustomerStatus('Pinned status', $this->ulid(self::SECOND)));
    }

    public function testValuesThatDifferInCaseAreDifferent(): void
    {
        $this->statuses->save(new CustomerStatus('PINNED status', $this->ulid(self::SECOND)));
        $this->detachAll();

        self::assertNotNull($this->statuses->find($this->ulid(self::FIRST)));
        self::assertNotNull($this->statuses->find($this->ulid(self::SECOND)));
    }

    public function testDeleteRemovesTheRow(): void
    {
        $this->statuses->delete($this->status);
        $this->detachAll();

        self::assertNull($this->statuses->find($this->ulid(self::FIRST)));
    }

    public function testDeleteByValueRemovesTheRow(): void
    {
        $this->statuses->deleteByValue('Pinned status');
        $this->detachAll();

        self::assertNull($this->statuses->find($this->ulid(self::FIRST)));
    }
}
