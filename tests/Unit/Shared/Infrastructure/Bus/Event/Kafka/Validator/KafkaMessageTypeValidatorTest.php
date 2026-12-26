<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Kafka\Validator;

use App\Shared\Application\Command\CacheRefreshCommand;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelope;
use App\Shared\Infrastructure\Bus\Event\Kafka\Validator\KafkaMessageTypeValidator;
use App\Shared\Infrastructure\Bus\Event\Tenant\TenantStamp;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\BusNameStamp;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\SerializerStamp;

final class KafkaMessageTypeValidatorTest extends UnitTestCase
{
    private const STAMP = 'X-Message-Stamp-';

    public function testAcceptsWhatTheServiceSends(): void
    {
        $validator = new KafkaMessageTypeValidator();

        $validator->validate(['type' => CacheRefreshCommand::class]);
        $validator->validate([
            'Content-Type' => 'application/json',
            self::STAMP . BusNameStamp::class => '[]',
            self::STAMP . DelayStamp::class => '[]',
            self::STAMP . ErrorDetailsStamp::class => '[]',
            self::STAMP . RedeliveryStamp::class => '[]',
            self::STAMP . SentToFailureTransportStamp::class => '[]',
            self::STAMP . TenantStamp::class => '[]',
            'type' => DomainEventEnvelope::class,
        ]);

        $this->expectNotToPerformAssertions();
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public function foreignHeaders(): iterable
    {
        $message = 'The type of the message is not accepted.';
        $stamp = 'A stamp of the message is not accepted.';
        $type = ['type' => DomainEventEnvelope::class];

        yield 'no type' => [[], $message];
        yield 'any class' => [['type' => \PDO::class], $message];
        yield 'a console command' => [['type' => RunCommandMessage::class], $message];
        yield 'a class as a stamp' => [
            [...$type, self::STAMP . DelayStamp::class => '[]', self::STAMP . \PDO::class => '[]'],
            $stamp,
        ];
        yield 'a stamp that calls code' => [
            [...$type, self::STAMP . SerializerStamp::class => '[]'],
            $stamp,
        ];
        yield 'a stamp that skips the handler' => [
            [...$type, self::STAMP . HandledStamp::class => '[]'],
            $stamp,
        ];
        yield 'an unknown stamp' => [[...$type, self::STAMP . 'No\Such' => '[]'], $stamp];
    }

    /**
     * @dataProvider foreignHeaders
     *
     * @param array<string, string> $headers
     */
    public function testRefusesEveryOtherClass(array $headers, string $error): void
    {
        $this->expectException(MessageDecodingFailedException::class);
        $this->expectExceptionMessage($error);

        (new KafkaMessageTypeValidator())->validate($headers);
    }
}
