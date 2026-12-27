<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Kafka\Validator;

use App\Shared\Application\Command\CacheRefreshCommand;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelope;
use App\Shared\Infrastructure\Bus\Event\Tenant\TenantStamp;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\BusNameStamp;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;

/**
 * The headers of a message name the classes that the serializer creates. Only those that this
 * service sends are accepted, before anything is created.
 */
final readonly class KafkaMessageTypeValidator
{
    private const MESSAGES = [DomainEventEnvelope::class, CacheRefreshCommand::class];
    private const STAMP_PREFIX = 'X-Message-Stamp-';

    /**
     * What Messenger and this service add on the way to the dead letters. Other stamps give a
     * message power over the worker: `SerializerStamp` can name code that decoding calls.
     */
    private const STAMPS = [
        BusNameStamp::class,
        DelayStamp::class,
        ErrorDetailsStamp::class,
        RedeliveryStamp::class,
        SentToFailureTransportStamp::class,
        TenantStamp::class,
    ];

    /**
     * @param array<string, string> $headers
     */
    public function validate(array $headers): void
    {
        if (! in_array($headers['type'] ?? null, self::MESSAGES, true)) {
            throw new MessageDecodingFailedException('The type of the message is not accepted.');
        }

        foreach (array_keys($headers) as $name) {
            $this->validateStamp((string) $name);
        }
    }

    private function validateStamp(string $header): void
    {
        if (! str_starts_with($header, self::STAMP_PREFIX)) {
            return;
        }

        if (! in_array(substr($header, strlen(self::STAMP_PREFIX)), self::STAMPS, true)) {
            throw new MessageDecodingFailedException('A stamp of the message is not accepted.');
        }
    }
}
