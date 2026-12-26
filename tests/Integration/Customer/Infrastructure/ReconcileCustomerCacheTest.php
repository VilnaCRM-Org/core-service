<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer\Infrastructure;

use App\Core\Customer\Application\Command\ReconcileCustomerCacheCommand;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Uid\Ulid;

/**
 * A change past the ORM stands for a process that ended before it could clear the cache.
 */
final class ReconcileCustomerCacheTest extends PinningTestCase
{
    public function testACustomerThatChangedJustNowIsReadAgain(): void
    {
        $this->givenChangePastTheOrm('14 minutes');
        self::assertSame('Pinned customer', $this->customers->find(self::FIRST)?->getInitials());

        $this->reconcile(1);

        self::assertSame('Changed', $this->customers->find(self::FIRST)?->getInitials());
    }

    public function testAnOlderChangeWaitsForTheLifetimeOfTheEntry(): void
    {
        $this->givenChangePastTheOrm('16 minutes');

        $this->reconcile(0);

        self::assertSame('Pinned customer', $this->customers->find(self::FIRST)?->getInitials());
    }

    private function givenChangePastTheOrm(string $age): void
    {
        $this->givenCustomer();
        $this->detachAll();
        $this->customers->find(self::FIRST);
        self::getContainer()->get('doctrine.dbal.default_connection')->executeStatement(
            "UPDATE customers SET initials = 'Changed', updated_at = CURRENT_TIMESTAMP - CAST(? AS INTERVAL) WHERE id = ?",
            [$age, Ulid::fromString(self::FIRST)->toRfc4122()]
        );
        $this->detachAll();
    }

    private function reconcile(int $customers): void
    {
        $tester = new CommandTester(
            self::getContainer()->get(ReconcileCustomerCacheCommand::class)
        );
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString(
            sprintf('entries of %d customer(s)', $customers),
            $tester->getDisplay()
        );
        $this->detachAll();
    }
}
