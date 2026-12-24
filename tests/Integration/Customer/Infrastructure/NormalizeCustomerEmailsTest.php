<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer\Infrastructure;

use App\Core\Customer\Application\Command\NormalizeCustomerEmailsCommand;
use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Repository\CustomerStreamRepositoryInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Uid\Ulid;

final class NormalizeCustomerEmailsTest extends PinningTestCase
{
    /**
     * The first customer loses the race for its address. The failed save replaces
     * the entity manager, and the other customers must still be updated.
     */
    public function testGoesOnAfterALostRace(): void
    {
        $this->givenCustomer(self::FIRST, 'first@example.com');
        $this->givenCustomer(self::SECOND, 'second@example.com');
        $this->givenCustomer(self::THIRD, 'taken@example.com');
        $this->setEmail(self::FIRST, 'Taken@Example.com');
        $this->setEmail(self::SECOND, 'Second@Example.com');
        $this->givenCustomer('01JKX8XGHVDZ46MWYMZT94YER7', 'fourth@example.com');
        $this->setEmail('01JKX8XGHVDZ46MWYMZT94YER7', 'Fourth@Example.com');
        $this->detachAll();

        $tester = new CommandTester(
            new NormalizeCustomerEmailsCommand($this->blindToConflicts())
        );
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString(
            'Normalized 2 customer email(s); skipped 1 conflicting record(s).',
            (string) preg_replace('/\s+/', ' ', $tester->getDisplay())
        );
        self::assertSame(
            ['Taken@Example.com', 'second@example.com', 'taken@example.com', 'fourth@example.com'],
            self::getContainer()->get('doctrine.dbal.default_connection')
                ->fetchFirstColumn('SELECT email FROM customers ORDER BY id')
        );
    }

    /**
     * The real repository, but its conflict check runs too early to see a
     * concurrent insert.
     */
    private function blindToConflicts(): CustomerStreamRepositoryInterface
    {
        $real = self::getContainer()->get(CustomerStreamRepositoryInterface::class);
        $repository = $this->createMock(CustomerStreamRepositoryInterface::class);
        $repository->method('findByEmail')->willReturn(null);
        $repository->method('findAllIterable')->willReturnCallback($real->findAllIterable(...));
        $repository->method('save')->willReturnCallback(
            static fn (Customer $customer) => $real->save($customer)
        );

        return $repository;
    }

    private function setEmail(string $ulid, string $email): void
    {
        self::getContainer()->get('doctrine.dbal.default_connection')->executeStatement(
            'UPDATE customers SET email = :email WHERE id = :id',
            ['email' => $email, 'id' => Ulid::fromString($ulid)->toRfc4122()]
        );
    }
}
