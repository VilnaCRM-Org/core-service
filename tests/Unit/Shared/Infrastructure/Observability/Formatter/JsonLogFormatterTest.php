<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability\Formatter;

use App\Shared\Infrastructure\Observability\Formatter\JsonLogFormatter;
use App\Tests\Unit\UnitTestCase;
use DateTimeImmutable;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class JsonLogFormatterTest extends UnitTestCase
{
    private const TRACE_ID = '4bf92f3577b34da6a3ce929d0e0e4736';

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
            'message' => 'GET /a/b',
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

    public function testPersonalDataInTextsIsTakenOut(): void
    {
        foreach ($this->personalTexts() as $case => [$text, $expected]) {
            $record = json_decode(
                $this->format('', $text, ['text' => $text]),
                true,
                flags: JSON_THROW_ON_ERROR
            );

            self::assertSame($expected, $record['message'], $case);
            self::assertSame(['text' => $expected], $record['context'], $case);
        }
    }

    public function testInvalidBytesDoNotLoseTheRecord(): void
    {
        self::assertStringContainsString('"message":"bad \ufffd"', $this->format('', "bad \xff", []));
    }

    public function testAnInvalidTraceparentIsIgnored(): void
    {
        foreach ($this->headersWithoutTraceId() as $case => $header) {
            $record = json_decode(
                $this->format($header, 'm', []),
                true,
                flags: JSON_THROW_ON_ERROR
            );

            self::assertSame(['time', 'level', 'message'], array_keys($record), $case);
        }
    }

    public function testWorksOutsideARequest(): void
    {
        $line = (new JsonLogFormatter(new RequestStack()))('info', 'm', []);

        self::assertStringEndsWith('"level":"info","message":"m"}', $line);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    private function personalTexts(): iterable
    {
        yield 'query' => ['GET http://h/api?email=j%40x.io&a=1 done', 'GET http://h/api?REDACTED done'];
        yield 'referrer' => [
            'No route found for "GET http://h/x" (from "https://crm.test/customers/jane")',
            'No route found for "GET http://h/x"',
        ];
        yield 'duplicate key' => [
            'E11000 index: email_1 dup key: { email: "jane@example.com" }',
            'E11000 index: email_1 dup key: { email: "REDACTED" }',
        ];
        yield 'two addresses' => ["<a@x.io>, 'b@x.io'", "<REDACTED>, 'REDACTED'"];
        yield 'login in a URL' => ['postgresql://user:secret@db/x', 'postgresql://user:REDACTED'];
        yield 'nothing personal' => ['Is it ready? "yes" at 10:30', 'Is it ready? "yes" at 10:30'];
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
        $stack = new RequestStack();
        $stack->push($request);
        $stack->push(new Request());

        return (new JsonLogFormatter($stack))('error', $message, $context);
    }
}
