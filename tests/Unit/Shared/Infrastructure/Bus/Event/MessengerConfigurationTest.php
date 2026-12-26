<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event;

use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Yaml\Yaml;

/**
 * The transports, the topics and the worker name the same things, and the platform creates the topics.
 */
final class MessengerConfigurationTest extends UnitTestCase
{
    private const string ROOT = __DIR__ . '/../../../../../..';
    private const int REMEMBERED_MS = 14 * 24 * 3600 * 1000;

    public function testNoTransportCreatesItsTopic(): void
    {
        foreach ($this->transports() as $name => $transport) {
            self::assertArrayNotHasKey('auto_setup', $transport['options'] ?? [], $name);
            self::assertStringNotContainsString('auto_setup', $this->dsn($transport), $name);
        }
    }

    public function testEachTransportHasATopic(): void
    {
        $used = [];
        foreach ($this->transports() as $transport) {
            $used[] = substr($this->dsn($transport), strlen('kafka://'));
        }

        self::assertEqualsCanonicalizing(array_column($this->topics(), 'name'), $used);
    }

    public function testAHandledMessageIsRememberedForLongerThanAnyConsumedTopicKeepsIt(): void
    {
        foreach ($this->topics() as $topic) {
            if (! str_ends_with($topic['name'], '.dlq')) {
                self::assertLessThan(
                    self::REMEMBERED_MS,
                    // Kafka deletes a whole segment after its newest message.
                    $topic['retention.ms'] + $topic['segment.ms'],
                    $topic['name']
                );
            }
        }
    }

    public function testTheWorkerReadsEverythingButTheDeadLetters(): void
    {
        $compose = Yaml::parseFile(
            self::ROOT . '/docker-compose.override.yml',
            Yaml::PARSE_CUSTOM_TAGS
        );
        $expected = array_diff(array_keys($this->transports()), ['dead-domain-events']);

        self::assertSame(
            [...array_values($expected), 'scheduler_default'],
            array_values(array_filter(
                array_slice($compose['services']['worker']['command'], 3),
                static fn (string $argument): bool => ! str_starts_with($argument, '--')
            ))
        );
    }

    /**
     * @return array<string, array{dsn: string, options?: array<string, string>}>
     */
    private function transports(): array
    {
        return Yaml::parseFile(self::ROOT . '/config/packages/messenger.yaml')['framework']['messenger']['transports'];
    }

    /**
     * @return list<array{name: string, partitions: int, 'retention.ms': int, 'segment.ms': int}>
     */
    private function topics(): array
    {
        return Yaml::parseFile(self::ROOT . '/deploy/kafka/topics.yaml')['topics'];
    }

    /**
     * @param array{dsn: string} $transport
     */
    private function dsn(array $transport): string
    {
        self::assertSame(1, preg_match('/^%env\((\w+)\)%$/', $transport['dsn'], $matches));

        return (new Dotenv())->parse((string) file_get_contents(self::ROOT . '/.env'))[$matches[1]];
    }
}
