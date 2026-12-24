<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\Formatter;

use DateTimeImmutable;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * One log record as one line of JSON, with the trace id of the W3C `traceparent` header.
 *
 * Of the context only scalars and the place of an exception are written, and no stack trace,
 * which Symfony adds for every refused token: objects such as a request or an entity can hold personal data. Messages of the framework can too, so the
 * referrer, query strings and e-mail addresses are taken out of every text.
 */
final readonly class JsonLogFormatter
{
    private const TRACEPARENT = '/^[0-9a-f]{2}-([0-9a-f]{32})-[0-9a-f]{16}-[0-9a-f]{2}$/D';
    private const PERSONAL = [
        '/ \(from "[^"]*"\)/' => '',
        '/\?[^\s"]+/' => '?REDACTED',
        '/(?<![^\s"\'<>:])[^\s"\'<>:@]++@[^\s"\'<>]+/' => 'REDACTED',
    ];

    public function __construct(private RequestStack $requestStack)
    {
    }

    /**
     * @param array<string, array|bool|float|int|object|string|null> $context
     */
    public function __invoke(string $level, string $message, array $context): string
    {
        return json_encode(array_filter([
            'time' => (new DateTimeImmutable())->format(DATE_RFC3339_EXTENDED),
            'level' => $level,
            'message' => $this->redact($message),
            'trace_id' => $this->traceId(),
            'context' => array_map(
                $this->describe(...),
                array_diff_key($context, array_flip(['trace']))
            ),
        ]), JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function describe(
        array|bool|float|int|object|string|null $value
    ): string|int|float|bool|null {
        return match (true) {
            $value instanceof \Throwable => sprintf(
                '%s at %s:%d',
                $value::class,
                $value->getFile(),
                $value->getLine()
            ),
            is_string($value) => $this->redact($value),
            is_scalar($value), $value === null => $value,
            default => get_debug_type($value),
        };
    }

    private function redact(string $text): string
    {
        return (string) preg_replace(array_keys(self::PERSONAL), self::PERSONAL, $text);
    }

    private function traceId(): string
    {
        $header = $this->requestStack->getMainRequest()?->headers->get('traceparent') ?? '';

        return preg_match(self::TRACEPARENT, $header, $matches) === 1 ? $matches[1] : '';
    }
}
