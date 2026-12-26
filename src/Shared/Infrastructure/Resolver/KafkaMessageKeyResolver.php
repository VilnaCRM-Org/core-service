<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Application\Command\CacheRefreshCommand;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelope;

/**
 * Messages with the same key keep their order. The key is the aggregate, or the cache entry.
 */
final readonly class KafkaMessageKeyResolver
{
    private const AGGREGATE_IDS = ['customer_id', 'customer_status_id', 'customer_type_id'];

    public function resolve(object $message): ?string
    {
        if ($message instanceof CacheRefreshCommand) {
            return $message->dedupeKey();
        }

        if (! $message instanceof DomainEventEnvelope) {
            return null;
        }

        $ids = array_intersect_key($message->body(), array_flip(self::AGGREGATE_IDS));

        return $ids === [] ? null : (string) current($ids);
    }
}
