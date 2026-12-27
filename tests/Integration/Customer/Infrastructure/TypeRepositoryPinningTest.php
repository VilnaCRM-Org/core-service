<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer\Infrastructure;

use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Domain\Exception\CustomerReferenceValueAlreadyUsedException;

final class TypeRepositoryPinningTest extends PinningTestCase
{
    public function testSaveAndFindRoundTrip(): void
    {
        $this->types->save(new CustomerType('Second value', $this->ulid(self::SECOND)));
        $this->detachAll();

        $found = $this->types->find($this->ulid(self::SECOND));

        self::assertInstanceOf(CustomerType::class, $found);
        self::assertSame('Second value', $found->getValue());
        self::assertSame(self::SECOND, $found->getUlid());
        self::assertNull($this->types->find($this->ulid(self::THIRD)));
    }

    public function testSavePersistsAChangedValue(): void
    {
        $this->type->setValue('Renamed');
        $this->types->save($this->type);
        $this->detachAll();

        self::assertSame('Renamed', $this->types->find($this->ulid(self::FIRST))->getValue());
    }

    public function testTwoRowsCannotShareAValue(): void
    {
        $this->expectException(CustomerReferenceValueAlreadyUsedException::class);

        $this->types->save(new CustomerType('Pinned type', $this->ulid(self::SECOND)));
    }

    public function testValuesThatDifferInCaseAreDifferent(): void
    {
        $this->types->save(new CustomerType('PINNED type', $this->ulid(self::SECOND)));
        $this->detachAll();

        self::assertNotNull($this->types->find($this->ulid(self::FIRST)));
        self::assertNotNull($this->types->find($this->ulid(self::SECOND)));
    }

    public function testDeleteRemovesTheRow(): void
    {
        $this->types->delete($this->type);
        $this->detachAll();

        self::assertNull($this->types->find($this->ulid(self::FIRST)));
    }

    public function testDeleteByValueRemovesTheRow(): void
    {
        $this->types->deleteByValue('Pinned type');
        $this->detachAll();

        self::assertNull($this->types->find($this->ulid(self::FIRST)));
    }
}
