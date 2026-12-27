<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Core\Customer\Domain\Event\CustomerCreatedEvent;
use App\Core\Customer\Domain\Event\CustomerDeletedEvent;
use App\Core\Customer\Domain\Event\CustomerStatusCreatedEvent;
use App\Core\Customer\Domain\Event\CustomerStatusUpdatedEvent;
use App\Core\Customer\Domain\Event\CustomerTypeCreatedEvent;
use App\Core\Customer\Domain\Event\CustomerTypeUpdatedEvent;
use App\Core\Customer\Domain\Event\CustomerUpdatedEvent;
use App\Shared\Domain\Bus\Event\DomainEvent;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelope;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventFactory;
use Opis\JsonSchema\Validator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Uid\Ulid;

/**
 * Every event leaves this service in the envelope of the platform.
 */
final class EventEnvelopeContractTest extends KernelTestCase
{
    private const CONTRACT = __DIR__ . '/../../Support/EventEnvelope';
    private const USER_ID = '018f3f0c-1b2d-7c3e-8f4a-5b6c7d8e9f00';

    public function testTheSchemaJudgesTheExamplesOfThePlatform(): void
    {
        foreach (['valid' => true, 'invalid' => false] as $folder => $expected) {
            $files = glob(self::CONTRACT . "/examples/{$folder}/*.json");
            self::assertNotEmpty($files);
            foreach ($files as $file) {
                self::assertSame($expected, $this->isValid((string) file_get_contents($file)), $file);
            }
        }
    }

    public function testEveryEventFollowsTheContractAndCanBeReadAgain(): void
    {
        foreach ($this->events() as $event) {
            $message = $this->send($event);

            self::assertTrue($this->isValid($message['body']), $message['body']);
            self::assertStringNotContainsString('App\\\\', $message['body']);
            // The schema refuses only a member with exactly the name "email".
            self::assertDoesNotMatchRegularExpression('/@|email/i', $message['body']);
            $read = $this->serializer()->decode($message)->getMessage();
            self::assertInstanceOf(DomainEventEnvelope::class, $read);
            $copy = (new DomainEventFactory())->fromEnvelope($read);
            self::assertInstanceOf($event::class, $copy);
            self::assertSame($event->eventId(), $copy->eventId());
            self::assertSame($event->toPrimitives(), $copy->toPrimitives());
        }
    }

    public function testNoEventIsForgottenHere(): void
    {
        $files = glob(__DIR__ . '/../../../src/Core/*/Domain/Event/*.php');

        self::assertSame(
            array_map(static fn (string $file): string => basename($file, '.php'), $files),
            array_map(static fn (DomainEvent $event): string => basename(
                str_replace('\\', '/', $event::class)
            ), $this->events())
        );
    }

    public function testNamesTheTenantAndTheUserOfTheRequest(): void
    {
        self::getContainer()->get('security.token_storage')->setToken(
            new UsernamePasswordToken(new InMemoryUser(self::USER_ID, null), 'main')
        );

        $event = json_decode($this->send(new CustomerCreatedEvent('1'))['body'], true);

        self::assertSame(self::USER_ID, $event['actorId']);
        self::assertSame($_ENV['CORE_DEFAULT_TENANT_ID'], $event['tenantId']);
        self::assertSame(['customer_id' => '1'], $event['data']);
    }

    public function testReadsEveryValidExample(): void
    {
        foreach (glob(self::CONTRACT . '/examples/valid/*.json') as $file) {
            $body = (string) file_get_contents($file);
            $envelope = $this->serializer()->decode([
                'body' => $body,
                'headers' => ['type' => DomainEventEnvelope::class],
            ])->getMessage();

            self::assertSame(json_decode($body, true)['id'], $envelope->eventId());
        }
    }

    /**
     * @return list<DomainEvent> in the order of their names
     */
    private function events(): array
    {
        $id = (string) new Ulid();

        return [
            new CustomerCreatedEvent($id),
            new CustomerDeletedEvent($id),
            new CustomerStatusCreatedEvent($id, 'Active'),
            new CustomerStatusUpdatedEvent($id, 'Active'),
            new CustomerTypeCreatedEvent($id, 'Lead'),
            new CustomerTypeUpdatedEvent($id, 'Lead', 'Prospect'),
            new CustomerUpdatedEvent($id),
        ];
    }

    /**
     * @return array{body: string, headers: array<string, string>} what the broker gets
     */
    private function send(DomainEvent $event): array
    {
        $transport = self::getContainer()->get('messenger.transport.domain-events');
        $transport->reset();

        self::assertTrue(self::getContainer()->get('app.test.event_dispatcher')->dispatch($event));

        return $this->serializer()->encode(new Envelope($transport->getSent()[0]->getMessage()));
    }

    private function serializer(): SerializerInterface
    {
        return self::getContainer()->get('messenger.transport.symfony_serializer');
    }

    private function isValid(string $event): bool
    {
        return (new Validator())->validate(
            json_decode($event),
            (string) file_get_contents(self::CONTRACT . '/v1.schema.json')
        )->isValid();
    }
}
