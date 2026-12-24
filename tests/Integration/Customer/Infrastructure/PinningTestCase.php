<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer\Infrastructure;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Domain\Factory\CustomerFactoryInterface;
use App\Core\Customer\Domain\Repository\CustomerRepositoryInterface;
use App\Core\Customer\Domain\Repository\StatusRepositoryInterface;
use App\Core\Customer\Domain\Repository\TypeRepositoryInterface;
use App\Shared\Domain\ValueObject\Ulid;
use App\Tests\Integration\PersistencePurger;
use App\Tests\Support\TestTenant;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Runs against the real storage through the Domain interfaces only, so the same
 * tests pin the behaviour of any persistence implementation.
 */
abstract class PinningTestCase extends KernelTestCase
{
    protected const string FIRST = '01JKX8XGHVDZ46MWYMZT94YER4';
    protected const string SECOND = '01JKX8XGHVDZ46MWYMZT94YER5';
    protected const string THIRD = '01JKX8XGHVDZ46MWYMZT94YER6';

    protected CustomerRepositoryInterface $customers;
    protected StatusRepositoryInterface $statuses;
    protected TypeRepositoryInterface $types;
    protected CustomerType $type;
    protected CustomerStatus $status;

    protected function setUp(): void
    {
        parent::setUp();

        $container = self::getContainer();
        $this->customers = $container->get(CustomerRepositoryInterface::class);
        $this->statuses = $container->get(StatusRepositoryInterface::class);
        $this->types = $container->get(TypeRepositoryInterface::class);
        (new PersistencePurger())->purge($container);
        $container->get('cache.customer')->clear();

        $this->type = new CustomerType('Pinned type', $this->ulid(self::FIRST));
        $this->status = new CustomerStatus('Pinned status', $this->ulid(self::FIRST));
        $this->types->save($this->type);
        $this->statuses->save($this->status);
    }

    protected function ulid(string $value): Ulid
    {
        return new Ulid($value);
    }

    /**
     * Forget managed objects, so the next read comes from the storage.
     */
    protected function detachAll(): void
    {
        (new PersistencePurger())->clear(self::getContainer());
    }

    protected function givenCustomer(
        string $ulid = self::FIRST,
        string $email = 'pinned@example.com'
    ): Customer {
        $customer = self::getContainer()->get(CustomerFactoryInterface::class)->create(
            'Pinned customer',
            $email,
            '+380501234567',
            'Pinned source',
            $this->type,
            $this->status,
            true,
            $this->ulid($ulid),
            (new TestTenant())->id()
        );
        $this->customers->save($customer);

        return $customer;
    }
}
