<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer\Infrastructure;

use App\Core\Customer\Domain\Exception\CustomerEmailAlreadyUsedException;

/**
 * A failed flush closes the entity manager. The worker process goes on, so the
 * same services must work again at once and in the next request.
 */
final class ClosedEntityManagerTest extends PinningTestCase
{
    public function testTheSameServicesWorkAfterAUniqueViolation(): void
    {
        $this->givenCustomer(self::FIRST, 'taken@example.com');
        $this->failToSaveADuplicate();

        $this->reloadReferences();
        $this->givenCustomer(self::THIRD, 'free@example.com');

        self::assertNotNull($this->customers->findByEmail('free@example.com'));
        self::assertNull($this->customers->find(self::SECOND));
    }

    public function testTheNextWorkerRequestWorksAfterAUniqueViolation(): void
    {
        $this->givenCustomer(self::FIRST, 'taken@example.com');
        $this->failToSaveADuplicate();

        self::getContainer()->get('services_resetter')->reset();

        $this->reloadReferences();
        $this->givenCustomer(self::THIRD, 'free@example.com');
        $this->detachAll();

        self::assertNotNull($this->customers->find(self::THIRD));
    }

    private function failToSaveADuplicate(): void
    {
        try {
            $this->givenCustomer(self::SECOND, 'taken@example.com');
        } catch (CustomerEmailAlreadyUsedException) {
            return;
        }

        self::fail('The unique key must reject the second customer.');
    }

    private function reloadReferences(): void
    {
        $this->type = $this->types->find(self::FIRST);
        $this->status = $this->statuses->find(self::FIRST);
    }
}
