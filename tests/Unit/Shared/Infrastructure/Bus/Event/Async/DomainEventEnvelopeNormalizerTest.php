<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Async;

use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelope;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelopeNormalizer;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;

final class DomainEventEnvelopeNormalizerTest extends UnitTestCase
{
    private const EVENT = [
        'id' => 'event-1',
        'type' => 'customer.created',
        'occurredAt' => '2026-12-27T10:15:30Z',
        'data' => ['customer_id' => '1'],
        'tenantId' => 'tenant',
        'actorId' => 'actor',
    ];

    private DomainEventEnvelopeNormalizer $normalizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->normalizer = new DomainEventEnvelopeNormalizer();
    }

    public function testWritesTheEnvelopeOfThePlatform(): void
    {
        self::assertSame(self::EVENT, $this->normalizer->normalize(new DomainEventEnvelope(
            'event-1',
            'customer.created',
            '2026-12-27T14:15:30+04:00',
            ['customer_id' => '1'],
            'tenant',
            'actor'
        )));
    }

    public function testLeavesOutWhatIsNotKnownAndKeepsDataAnObject(): void
    {
        self::assertSame(
            '{"id":"event-1","type":"a","occurredAt":"2026-12-27T10:15:30Z","data":{}}',
            json_encode($this->normalizer->normalize(
                new DomainEventEnvelope('event-1', 'a', '2026-12-27T10:15:30Z', [])
            ))
        );
    }

    public function testKeepsAnEmptyValueInTheData(): void
    {
        $body = ['customer_status_id' => '1', 'previous_value' => null];
        $event = $this->normalizer->normalize(new DomainEventEnvelope('e', 'a', '2026-12-27T10:15:30Z', $body));

        self::assertSame($body, $event['data']);
    }

    public function testReadsWhatItWrote(): void
    {
        self::assertSame(self::EVENT, $this->normalizer->normalize($this->read(self::EVENT)));
    }

    public function testReadsAnEventWithoutTenantAndActorAndIgnoresUnknownMembers(): void
    {
        $event = array_diff_key(self::EVENT, ['tenantId' => 1, 'actorId' => 1]);
        $envelope = $this->read([...$event, 'traceId' => 'x']);

        self::assertNull($envelope->tenantId());
        self::assertNull($envelope->actorId());
    }

    public function testRefusesAnEventWithoutARequiredMember(): void
    {
        foreach (['id', 'type', 'occurredAt', 'data'] as $member) {
            foreach ([array_diff_key(self::EVENT, [$member => 1]), [...self::EVENT, $member => 1]] as $event) {
                try {
                    $this->read($event);
                    self::fail("An event with a wrong {$member} was read.");
                } catch (UnexpectedValueException $exception) {
                    self::assertSame("The event has no valid \"{$member}\".", $exception->getMessage());
                }
            }
        }
    }

    public function testIsResponsibleForTheEnvelopeOnly(): void
    {
        $envelope = $this->read(self::EVENT);

        self::assertTrue($this->normalizer->supportsNormalization($envelope));
        self::assertFalse($this->normalizer->supportsNormalization($this));
        self::assertTrue($this->normalizer->supportsDenormalization([], DomainEventEnvelope::class));
        self::assertFalse($this->normalizer->supportsDenormalization([], self::class));
        self::assertSame([DomainEventEnvelope::class => true], $this->normalizer->getSupportedTypes('json'));
    }

    /**
     * @param array<string, mixed> $event
     */
    private function read(array $event): DomainEventEnvelope
    {
        return $this->normalizer->denormalize($event, DomainEventEnvelope::class);
    }
}
