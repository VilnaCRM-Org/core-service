<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Async;

use ArrayObject;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Writes and reads the event envelope of the platform (docs/platform.md, "Events").
 *
 * `tenantId` and `actorId` are additions of this service. The contract lets a producer add members,
 * and a consumer must ignore those that it does not know.
 */
final readonly class DomainEventEnvelopeNormalizer implements
    NormalizerInterface,
    DenormalizerInterface
{
    /**
     * @param array<string, string|bool|int|object> $context
     *
     * @return array<string, string|object|array<string, string|object|null>>
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        return array_filter([
            'id' => $data->eventId(),
            'type' => $data->eventName(),
            'occurredAt' => (new DateTimeImmutable($data->occurredOn()))
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s\Z'),
            // The contract wants an object, and PHP writes an empty array as a list.
            'data' => $data->body() === [] ? new ArrayObject() : $data->body(),
            'tenantId' => $data->tenantId(),
            'actorId' => $data->actorId(),
        ], static fn (mixed $member): bool => $member !== null);
    }

    /**
     * @param array<string, string|bool|int|object> $context
     */
    public function denormalize(
        mixed $data,
        string $type,
        ?string $format = null,
        array $context = []
    ): DomainEventEnvelope {
        foreach (['id', 'type', 'occurredAt'] as $member) {
            if (! is_string($data[$member] ?? null)) {
                throw new UnexpectedValueException("The event has no valid \"{$member}\".");
            }
        }

        if (! is_array($data['data'] ?? null)) {
            throw new UnexpectedValueException('The event has no valid "data".');
        }

        return new DomainEventEnvelope(
            $data['id'],
            $data['type'],
            $data['occurredAt'],
            $data['data'],
            $data['tenantId'] ?? null,
            $data['actorId'] ?? null
        );
    }

    /**
     * @param array<string, string|bool|int|object> $context
     */
    public function supportsNormalization(
        mixed $data,
        ?string $format = null,
        array $context = []
    ): bool {
        return $data instanceof DomainEventEnvelope;
    }

    /**
     * @param array<string, string|bool|int|object> $context
     */
    public function supportsDenormalization(
        mixed $data,
        string $type,
        ?string $format = null,
        array $context = []
    ): bool {
        return $type === DomainEventEnvelope::class;
    }

    /**
     * @return array<class-string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [DomainEventEnvelope::class => true];
    }
}
