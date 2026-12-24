<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Bus\Event;

use App\Tests\Unit\Shared\Infrastructure\Bus\Event\Stub\TestDomainEvent;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;

final class DomainEventTest extends UnitTestCase
{
    public function testGeneratedEventIdsAreValidUuidVersion7WithTheCurrentTime(): void
    {
        $variants = [];
        for ($i = 0; $i < 200; ++$i) {
            $before = (int) (microtime(true) * 1000);
            $eventId = (new TestDomainEvent('id', 'value'))->eventId();
            $after = (int) (microtime(true) * 1000);

            $uuid = Uuid::fromRfc4122($eventId);
            self::assertInstanceOf(UuidV7::class, $uuid);
            $time = (int) $uuid->getDateTime()->format('Uv');
            self::assertGreaterThanOrEqual($before, $time);
            self::assertLessThanOrEqual($after, $time);
            $variants[$eventId[19]] = true;
        }

        ksort($variants, SORT_STRING);
        self::assertSame(['8', '9', 'a', 'b'], array_map(strval(...), array_keys($variants)));
    }
}
