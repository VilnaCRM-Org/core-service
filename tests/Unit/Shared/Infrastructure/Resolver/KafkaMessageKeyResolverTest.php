<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Resolver;

use App\Shared\Application\Command\CacheRefreshCommand;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelope;
use App\Shared\Infrastructure\Resolver\KafkaMessageKeyResolver;
use App\Tests\Unit\Shared\Infrastructure\Bus\Event\Async\Stub\TestDomainEvent;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Uid\Ulid;

final class KafkaMessageKeyResolverTest extends UnitTestCase
{
    public function testUsesTheAggregateOfAnEvent(): void
    {
        foreach (['customer_id', 'customer_status_id', 'customer_type_id'] as $name) {
            self::assertSame('id-1', $this->keyOf(['value' => 'x', $name => 'id-1']));
        }
    }

    public function testTurnsAnIdObjectIntoAKey(): void
    {
        $ulid = new Ulid();

        self::assertSame((string) $ulid, $this->keyOf(['customer_id' => $ulid]));
    }

    public function testUsesTheCacheEntryOfARefresh(): void
    {
        $command = new CacheRefreshCommand(
            'customer',
            'detail',
            'id',
            'id-1',
            'repository_refresh',
            'event',
            'event-1',
            '2026-12-25T12:00:00+00:00',
            true,
            'refresh-1'
        );

        self::assertSame('refresh-1', (new KafkaMessageKeyResolver())->resolve($command));
    }

    public function testHasNoKeyForAnythingElse(): void
    {
        self::assertNull($this->keyOf(['value' => 'x']));
        self::assertNull((new KafkaMessageKeyResolver())->resolve(new \stdClass()));
    }

    /**
     * @param array<string, string|object> $body
     */
    private function keyOf(array $body): ?string
    {
        return (new KafkaMessageKeyResolver())->resolve(
            new DomainEventEnvelope(TestDomainEvent::class, $body, 'event-1', '2026-12-25T12:00:00+00:00')
        );
    }
}
