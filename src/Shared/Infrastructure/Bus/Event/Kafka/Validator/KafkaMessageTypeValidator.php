<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Kafka\Validator;

use App\Shared\Application\Command\CacheRefreshCommand;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * The headers of a message name the classes that the serializer creates. Only those that this
 * service sends are accepted, before anything is created.
 */
final readonly class KafkaMessageTypeValidator
{
    private const MESSAGES = [DomainEventEnvelope::class, CacheRefreshCommand::class];
    private const STAMP_PREFIX = 'X-Message-Stamp-';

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

        $class = substr($header, strlen(self::STAMP_PREFIX));
        if (! is_subclass_of($class, StampInterface::class)) {
            throw new MessageDecodingFailedException('A stamp of the message is not accepted.');
        }
    }
}
