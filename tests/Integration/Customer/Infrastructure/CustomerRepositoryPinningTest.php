<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer\Infrastructure;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Domain\Repository\CustomerStreamRepositoryInterface;
use App\Core\Customer\Domain\ValueObject\CustomerUpdate;

final class CustomerRepositoryPinningTest extends PinningTestCase
{
    public function testSavePersistsEveryField(): void
    {
        $saved = $this->givenCustomer();
        $this->detachAll();

        $found = $this->customers->findFresh($this->ulid(self::FIRST));

        self::assertInstanceOf(Customer::class, $found);
        self::assertNotSame($saved, $found);
        self::assertSame(self::FIRST, $found->getUlid());
        self::assertSame('Pinned customer', $found->getInitials());
        self::assertSame('pinned@example.com', $found->getEmail());
        self::assertSame('+380501234567', $found->getPhone());
        self::assertSame('Pinned source', $found->getLeadSource());
        self::assertTrue($found->isConfirmed());
    }

    public function testDatesKeepMillisecondsAndTheInstant(): void
    {
        $saved = $this->givenCustomer();
        $this->detachAll();

        $found = $this->customers->findFresh($this->ulid(self::FIRST));

        self::assertSame(
            $saved->getCreatedAt()->format('U.v'),
            $found->getCreatedAt()->format('U.v')
        );
        self::assertSame(
            $saved->getUpdatedAt()->format('U.v'),
            $found->getUpdatedAt()->format('U.v')
        );
        self::assertSame('+00:00', $found->getCreatedAt()->format('P'));
        self::assertSame('+00:00', $found->getUpdatedAt()->format('P'));
    }

    public function testReferencesResolveToTheStoredTypeAndStatus(): void
    {
        $this->givenCustomer();
        $this->detachAll();

        $found = $this->customers->findFresh($this->ulid(self::FIRST));

        self::assertInstanceOf(CustomerType::class, $found->getType());
        self::assertSame(self::FIRST, $found->getType()->getUlid());
        self::assertSame('Pinned type', $found->getType()->getValue());
        self::assertInstanceOf(CustomerStatus::class, $found->getStatus());
        self::assertSame(self::FIRST, $found->getStatus()->getUlid());
        self::assertSame('Pinned status', $found->getStatus()->getValue());
    }

    public function testFindAcceptsValueObjectAndString(): void
    {
        $this->givenCustomer();
        $this->detachAll();

        self::assertSame(self::FIRST, $this->customers->find($this->ulid(self::FIRST))?->getUlid());
        self::assertSame(self::FIRST, $this->customers->find(self::FIRST)?->getUlid());
        self::assertSame(self::FIRST, $this->customers->findFresh(self::FIRST)?->getUlid());
    }

    public function testUnknownIdentifiersReturnNull(): void
    {
        self::assertNull($this->customers->find($this->ulid(self::THIRD)));
        self::assertNull($this->customers->findFresh(self::THIRD));
        self::assertNull($this->customers->findByEmail('nobody@example.com'));
    }

    public function testEmailIsStoredAndLookedUpInLowerCase(): void
    {
        $this->givenCustomer(self::FIRST, 'Mixed.Case@Example.COM');
        $this->detachAll();

        $found = $this->customers->findByEmail('MIXED.case@example.com');

        self::assertSame('mixed.case@example.com', $found?->getEmail());
        self::assertSame(self::FIRST, $found?->getUlid());
    }

    public function testUpdatePersistsNewValuesAndAdvancesUpdatedAt(): void
    {
        $this->givenCustomer();
        $this->detachAll();
        $customer = $this->customers->findFresh(self::FIRST);
        $createdAt = $customer->getCreatedAt()->format('U.v');
        $updatedAt = $customer->getUpdatedAt()->format('U.v');
        usleep(2000);

        $this->customers->save($this->updated($customer));
        $this->detachAll();
        $found = $this->customers->findFresh(self::FIRST);

        self::assertSame('Changed', $found->getInitials());
        self::assertSame('changed@example.com', $found->getEmail());
        self::assertFalse($found->isConfirmed());
        self::assertSame($createdAt, $found->getCreatedAt()->format('U.v'));
        self::assertGreaterThan($updatedAt, $found->getUpdatedAt()->format('U.v'));
    }

    public function testDeleteRemovesAManagedCustomer(): void
    {
        $customer = $this->givenCustomer();

        $this->customers->delete($customer);
        $this->detachAll();

        self::assertNull($this->customers->findFresh(self::FIRST));
    }

    public function testDeleteByEmailIsCaseInsensitiveAndIgnoresUnknown(): void
    {
        $this->givenCustomer();
        $this->givenCustomer(self::SECOND, 'other@example.com');
        $this->detachAll();

        $this->customers->deleteByEmail('PINNED@example.com');
        $this->customers->deleteByEmail('nobody@example.com');
        $this->detachAll();

        self::assertNull($this->customers->findFresh(self::FIRST));
        self::assertNotNull($this->customers->findFresh(self::SECOND));
    }

    public function testDeleteByIdRemovesOnlyThatCustomer(): void
    {
        $this->givenCustomer();
        $this->givenCustomer(self::SECOND, 'other@example.com');
        $this->detachAll();

        $this->customers->deleteById($this->ulid(self::FIRST));
        $this->customers->deleteById($this->ulid(self::THIRD));
        $this->detachAll();

        self::assertNull($this->customers->findFresh(self::FIRST));
        self::assertNotNull($this->customers->findFresh(self::SECOND));
    }

    public function testFindAllIterableStreamsEveryCustomerOnce(): void
    {
        $this->givenCustomer(self::FIRST, 'a@example.com');
        $this->givenCustomer(self::SECOND, 'b@example.com');
        $this->givenCustomer(self::THIRD, 'c@example.com');
        $this->detachAll();
        $stream = self::getContainer()->get(CustomerStreamRepositoryInterface::class);

        $ids = [];
        foreach ($stream->findAllIterable() as $customer) {
            $ids[] = $customer->getUlid();
        }
        sort($ids);

        self::assertSame([self::FIRST, self::SECOND, self::THIRD], $ids);
    }

    private function updated(Customer $customer): Customer
    {
        $customer->update(new CustomerUpdate(
            'Changed',
            'Changed@Example.com',
            '+380507654321',
            'Changed source',
            $customer->getType(),
            $customer->getStatus(),
            false
        ));

        return $customer;
    }
}
