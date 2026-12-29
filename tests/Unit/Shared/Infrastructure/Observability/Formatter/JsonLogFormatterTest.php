<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability\Formatter;

use App\Shared\Infrastructure\Observability\Formatter\JsonLogFormatter;
use App\Shared\Infrastructure\Observability\Formatter\LogRedactor;
use App\Tests\Unit\UnitTestCase;
use DateTimeImmutable;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\DriverException;
use LogicException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Exception\EnvNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class JsonLogFormatterTest extends UnitTestCase
{
    private const TRACE_ID = '4bf92f3577b34da6a3ce929d0e0e4736';
    private const REQUEST_ID = '01JKX8XGHV0000000000000000';

    public function testLinesOutsideOfARequestShareTheIdOfTheRun(): void
    {
        $formatter = new JsonLogFormatter(new RequestStack(), new LogRedactor(), 'test');
        $id = json_decode($formatter('info', 'm', []), true)['request_id'];

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $id);
        self::assertSame($id, json_decode($formatter('info', 'n', []), true)['request_id']);
    }

    public function testWritesOneJsonLineWithTheTraceId(): void
    {
        $exception = new RuntimeException('jane@example.com is taken');
        $line = $this->format('00-' . self::TRACE_ID . '-00f067aa0ba902b7-01', 'GET /a/b', [
            'id' => 7,
            'ok' => true,
            'none' => null,
            'exception' => $exception,
            'request' => new Request(),
            'trace' => '#0 a.php(1): f()',
        ]);

        self::assertStringContainsString('GET /a/b', $line);
        self::assertStringNotContainsString("\n", $line);
        self::assertStringNotContainsString('jane@example.com', $line);
        $record = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        self::assertEqualsWithDelta(
            time(),
            (new DateTimeImmutable($record['time']))->getTimestamp(),
            2
        );
        unset($record['time']);
        self::assertSame([
            'level' => 'error',
            'service' => 'core-service',
            'env' => 'test',
            'message' => 'GET /a/b',
            'error_code' => 'framework',
            'request_id' => self::REQUEST_ID,
            'trace_id' => self::TRACE_ID,
            'context' => [
                'id' => 7,
                'ok' => true,
                'none' => null,
                'exception' => sprintf(
                    'RuntimeException at %s:%d',
                    $exception->getFile(),
                    $exception->getLine()
                ),
                'request' => Request::class,
            ],
        ], $record);
    }

    public function testTheTextOfAnExceptionAndOfItsCauseIsTakenOut(): void
    {
        $cause = new RuntimeException('Key (initials)=(Jane Doe) exists');
        $exception = new LogicException('wrapped: ' . $cause->getMessage(), 0, $cause);
        $record = $this->record('Uncaught "' . $exception->getMessage() . '"', [
            'detail' => 'because ' . $cause->getMessage(),
            'exception' => $exception,
        ]);

        self::assertSame('Uncaught "REDACTED"', $record['message']);
        self::assertSame('because REDACTED', $record['context']['detail']);
        self::assertSame(sprintf(
            'LogicException at %1$s:%2$d, caused by RuntimeException at %1$s:%3$d',
            __FILE__,
            $exception->getLine(),
            $cause->getLine()
        ), $record['context']['exception']);
    }

    public function testTheReasonOfAWrongDeploymentStays(): void
    {
        $refused = new ConnectionException($this->driverException('08006'), null);
        foreach ([
            new EnvNotFoundException('Environment variable not found: "REDIS_URL".'),
            new RuntimeException('Redis connection failed: WRONGPASS'),
            $refused,
        ] as $exception) {
            $record = $this->record('Because ' . $exception->getMessage(), ['exception' => $exception]);

            self::assertStringNotContainsString('jane@example.com', $record['message']);
            self::assertNotSame('Because REDACTED', $record['message']);
        }

        $exception = new LogicException('wrapped', 0, new RuntimeException('Redis connection failed: x'));
        self::assertSame(
            'REDACTED Redis connection failed: x',
            $this->record('wrapped Redis connection failed: x', ['e' => $exception])['message']
        );
    }

    public function testADatabaseErrorNamesItsCode(): void
    {
        $exception = new DriverException(
            $this->driverException('23505'),
            null
        );

        self::assertStringStartsWith(
            DriverException::class . ' [23505] at ',
            $this->record('m', ['exception' => $exception])['context']['exception']
        );
    }

    public function testTheErrorCodeStandsBesideTheMessage(): void
    {
        $record = $this->record('m', ['error_code' => 'cache_unavailable', 'id' => 7]);

        self::assertSame('cache_unavailable', $record['error_code']);
        self::assertSame(['id' => 7], $record['context']);
    }

    public function testTheLevelIsOneOfThePlatform(): void
    {
        $formatter = new JsonLogFormatter(new RequestStack(), new LogRedactor(), 'test');
        foreach ([
            'debug' => 'debug', 'info' => 'info', 'notice' => 'info', 'warning' => 'warn',
            'error' => 'error', 'critical' => 'error', 'alert' => 'error', 'emergency' => 'error',
        ] as $level => $expected) {
            $record = json_decode($formatter($level, 'm', []), true, flags: JSON_THROW_ON_ERROR);

            self::assertSame($expected, $record['level'], $level);
            self::assertSame(
                in_array($expected, ['warn', 'error'], true),
                isset($record['error_code']),
                $level
            );
        }
    }

    public function testSensitiveKeysAndLongValuesAreCut(): void
    {
        $record = $this->record(str_repeat('m', 1001) . ' ', [
            'email' => 'Jane',
            'password' => new Request(),
            'text' => 'jane@example.com ' . str_repeat('t', 200),
        ]);

        self::assertSame(str_repeat('m', 1000), $record['message']);
        self::assertSame([
            'email' => 'REDACTED',
            'password' => 'REDACTED',
            'text' => 'REDACTED ' . str_repeat('t', 191),
        ], $record['context']);
    }

    public function testInvalidBytesDoNotLoseTheRecord(): void
    {
        $line = $this->format('', "bad \xff", ["key \xff" => 1]);

        self::assertStringContainsString('"message":"bad ?"', $line);
        self::assertStringContainsString('{"key \ufffd":1}', $line);
    }

    public function testAnInvalidTraceparentIsIgnored(): void
    {
        foreach ($this->headersWithoutTraceId() as $case => $header) {
            $record = json_decode(
                $this->format($header, 'm', []),
                true,
                flags: JSON_THROW_ON_ERROR
            );

            self::assertArrayNotHasKey('trace_id', $record, $case);
        }
    }

    private function driverException(string $state): AbstractException
    {
        return new class('jane@example.com', $state) extends AbstractException {
        };
    }

    /**
     * @param array<string, array|bool|float|int|object|string|null> $context
     *
     * @return array<string, array<string, bool|float|int|string|null>|string>
     */
    private function record(string $message, array $context): array
    {
        return json_decode($this->format('', $message, $context), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return iterable<string, string>
     */
    private function headersWithoutTraceId(): iterable
    {
        yield 'none' => '';
        yield 'text before' => 'x00-' . self::TRACE_ID . '-00f067aa0ba902b7-01';
        yield 'text after' => '00-' . self::TRACE_ID . '-00f067aa0ba902b7-01x';
        yield 'line break after' => '00-' . self::TRACE_ID . "-00f067aa0ba902b7-01\n";
    }

    /**
     * @param array<string, array|bool|float|int|object|string|null> $context
     */
    private function format(string $traceparent, string $message, array $context): string
    {
        $request = new Request();
        $request->headers->set('traceparent', $traceparent);
        $request->attributes->set('_request_id', self::REQUEST_ID);
        $stack = new RequestStack();
        $stack->push($request);
        $stack->push(new Request());

        return (new JsonLogFormatter($stack, new LogRedactor(), 'test'))('error', $message, $context);
    }
}
