<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer\Infrastructure;

use App\Core\Customer\Application\Command\UpdateCustomerCommand;
use App\Core\Customer\Application\CommandHandler\UpdateCustomerCommandHandler;
use App\Core\Customer\Domain\ValueObject\CustomerUpdate;
use App\Shared\Application\Command\CacheRefreshCommand;
use Symfony\Component\Messenger\Envelope;
use Symfony\Contracts\Cache\ItemInterface;

final class CacheInvalidationPinningTest extends PinningTestCase
{
    private const string EMAIL = 'pinned@example.com';
    private const string NEW_EMAIL = 'renamed@example.com';

    public function testCreateInvalidatesTheCustomerTagsAndSchedulesARefresh(): void
    {
        $this->warm();

        $this->givenCustomer();

        $this->assertStillCached('other');
        $this->assertInvalidated('id', 'email', 'collection');
        $this->assertRefreshed(['customer_id', self::FIRST], ['email', self::EMAIL]);
    }

    public function testEmailChangeInvalidatesTheOldAndTheNewLookup(): void
    {
        $customer = $this->givenCustomer();
        $this->warm();

        $customer->setEmail(self::NEW_EMAIL);
        $this->customers->save($customer);

        $this->assertStillCached('other');
        $this->assertInvalidated('id', 'email', 'new-email', 'collection');
        $this->assertRefreshed(['customer_id', self::FIRST], ['email', self::NEW_EMAIL]);
    }

    public function testDeleteInvalidatesTheCustomerTags(): void
    {
        $customer = $this->givenCustomer();
        $this->warm();

        $this->customers->delete($customer);

        $this->assertStillCached('other', 'new-email');
        $this->assertInvalidated('id', 'email', 'collection');
        $this->assertRefreshed();
    }

    public function testTypeAndStatusChangesInvalidateEveryCustomerTag(): void
    {
        $this->warm();
        $this->type->setValue('Changed type');
        $this->types->save($this->type);
        $this->assertInvalidated('all', 'collection', 'reference');

        $this->warm();
        $this->status->setValue('Changed status');
        $this->statuses->save($this->status);
        $this->assertInvalidated('all', 'collection', 'reference');

        $this->assertRefreshed();
    }

    public function testCommandPathAddsTheDomainEventRefresh(): void
    {
        $customer = $this->givenCustomer();
        $this->warm();

        (self::getContainer()->get(UpdateCustomerCommandHandler::class))(
            new UpdateCustomerCommand($customer, new CustomerUpdate(
                'Changed',
                self::NEW_EMAIL,
                '1',
                'Changed',
                $this->type,
                $this->status,
                true
            ))
        );

        $this->assertInvalidated('id', 'email', 'new-email', 'collection');
        $this->assertRefreshed(
            ['customer_id', self::FIRST],
            ['email', self::NEW_EMAIL],
            ['customer_id', self::FIRST],
            ['email', self::NEW_EMAIL],
            ['email', self::EMAIL]
        );
    }

    /**
     * @return array<string, string>
     */
    private function tags(): array
    {
        return [
            'all' => 'customer',
            'id' => 'customer.' . self::FIRST,
            'other' => 'customer.' . self::THIRD,
            'email' => 'customer.email.' . hash('sha256', self::EMAIL),
            'new-email' => 'customer.email.' . hash('sha256', self::NEW_EMAIL),
            'collection' => 'customer.collection',
            'reference' => 'customer.reference',
        ];
    }

    private function warm(): void
    {
        $cache = self::getContainer()->get('cache.customer');
        $cache->clear();
        foreach ($this->tags() as $name => $tag) {
            $cache->get('pin.' . $name, static function (ItemInterface $item) use ($tag): string {
                $item->tag($tag);

                return 'warm';
            });
        }
        self::getContainer()->get('messenger.transport.cache-refresh')->reset();
    }

    private function assertInvalidated(string ...$names): void
    {
        foreach ($names as $name) {
            self::assertFalse($this->isCached($name), $name . ' must be invalidated');
        }
    }

    private function assertStillCached(string ...$names): void
    {
        foreach ($names as $name) {
            self::assertTrue($this->isCached($name), $name . ' must stay cached');
        }
    }

    private function isCached(string $name): bool
    {
        return self::getContainer()->get('cache.customer')->getItem('pin.' . $name)->isHit();
    }

    /**
     * @param array{string, string} ...$expected
     */
    private function assertRefreshed(array ...$expected): void
    {
        $sent = self::getContainer()->get('messenger.transport.cache-refresh')->getSent();
        $actual = array_map(
            static function (Envelope $envelope): array {
                $command = $envelope->getMessage();
                self::assertInstanceOf(CacheRefreshCommand::class, $command);

                return [$command->identifierName(), $command->identifierValue()];
            },
            $sent
        );
        sort($actual);
        sort($expected);

        self::assertSame($expected, $actual);
    }
}
