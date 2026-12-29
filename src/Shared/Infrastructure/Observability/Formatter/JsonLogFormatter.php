<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\Formatter;

use App\Shared\Infrastructure\EventListener\RequestIdListener;
use DateTimeImmutable;
use Doctrine\DBAL\Driver\Exception as DatabaseException;
use Doctrine\DBAL\Exception\ConnectionException;
use Psr\Log\LogLevel;
use Symfony\Component\DependencyInjection\Exception\EnvNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Throwable;

/**
 * One log record as one line of JSON, with the fields of the platform (docs/security.md).
 *
 * Of the context only scalars and the kind and place of an exception are written: objects such as
 * a request or an entity can hold personal data. So can the message of an exception, for example
 * the value that breaks a unique index, so it is taken out of every text, and the stack trace too.
 * Only a missing setting or a refused connection keeps its text.
 */
final readonly class JsonLogFormatter
{
    private const SERVICE = 'core-service';
    private const TRACEPARENT = '/^[0-9a-f]{2}-([0-9a-f]{32})-[0-9a-f]{16}-[0-9a-f]{2}$/D';
    private const REDACTED = 'REDACTED';
    /** The platform knows debug, info, warn and error. */
    private const LEVELS = [
        LogLevel::DEBUG => 'debug',
        LogLevel::INFO => 'info',
        LogLevel::NOTICE => 'info',
        LogLevel::WARNING => 'warn',
    ];
    /** The code of a warning or an error of a library, which names none. */
    private const NO_CODE = 'framework';
    /** How Symfony begins the text when Valkey refuses the connection. */
    private const NO_CACHE = 'Redis connection failed: ';
    private const MESSAGE_LENGTH = 1000;
    private const VALUE_LENGTH = 200;

    /** Joins the lines that belong to no request: of a command, a Job or the worker. */
    private string $runId;

    public function __construct(
        private RequestStack $requestStack,
        private LogRedactor $redactor,
        private string $environment
    ) {
        $this->runId = bin2hex(random_bytes(16));
    }

    /**
     * @param array<string, array|bool|float|int|object|string|null> $context
     */
    public function __invoke(string $level, string $message, array $context): string
    {
        $errors = $this->errorTexts($context);

        return json_encode(array_filter([
            'time' => (new DateTimeImmutable())->format(DATE_RFC3339_EXTENDED),
            'level' => self::LEVELS[$level] ?? 'error',
            'service' => self::SERVICE,
            'env' => $this->environment,
            'message' => $this->clean($message, $errors, self::MESSAGE_LENGTH),
            'error_code' => $this->errorCode($level, $context),
            'request_id' => $this->requestId(),
            'trace_id' => $this->traceId(),
            'context' => $this->values(
                array_diff_key($context, array_flip(['trace', 'error_code'])),
                $errors
            ),
        ]), JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, array|bool|float|int|object|string|null> $context
     */
    private function errorCode(string $level, array $context): string
    {
        if (is_string($context['error_code'] ?? null)) {
            return $context['error_code'];
        }

        return in_array(self::LEVELS[$level] ?? 'error', ['warn', 'error'], true)
            ? self::NO_CODE
            : '';
    }

    /**
     * @param array<string, array|bool|float|int|object|string|null> $context
     *
     * @return list<string>
     */
    private function errorTexts(array $context): array
    {
        $texts = [];
        foreach ($context as $value) {
            $error = $value;
            while ($error instanceof Throwable && ! $this->isAboutTheDeployment($error)) {
                $texts[] = $error->getMessage();
                $error = $error->getPrevious();
            }
        }

        return $texts;
    }

    /**
     * A missing setting or a refused connection. Its text says what to repair, and it comes from
     * before any data of a customer is read or sent.
     */
    private function isAboutTheDeployment(Throwable $error): bool
    {
        return $error instanceof EnvNotFoundException
            || $error instanceof ConnectionException
            || str_starts_with($error->getMessage(), self::NO_CACHE);
    }

    /**
     * @param array<string, array|bool|float|int|object|string|null> $context
     * @param list<string> $errors
     *
     * @return array<string, bool|float|int|string|null>
     */
    private function values(array $context, array $errors): array
    {
        $values = [];
        foreach ($context as $key => $value) {
            $values[$key] = $this->redactor->isSensitive((string) $key)
                ? self::REDACTED
                : $this->describe($value, $errors);
        }

        return $values;
    }

    /**
     * @param list<string> $errors
     */
    private function describe(
        array|bool|float|int|object|string|null $value,
        array $errors
    ): string|int|float|bool|null {
        return match (true) {
            $value instanceof Throwable => $this->places($value),
            is_string($value) => $this->clean($value, $errors, self::VALUE_LENGTH),
            is_scalar($value), $value === null => $value,
            default => get_debug_type($value),
        };
    }

    /**
     * The exception and its causes: class, code of the database and place.
     */
    private function places(Throwable $exception): string
    {
        $places = [];
        for ($error = $exception; $error instanceof Throwable; $error = $error->getPrevious()) {
            $state = $error instanceof DatabaseException ? $error->getSQLState() : null;
            $places[] = sprintf(
                '%s%s at %s:%d',
                $error::class,
                $state === null ? '' : ' [' . $state . ']',
                $error->getFile(),
                $error->getLine()
            );
        }

        return implode(', caused by ', $places);
    }

    /**
     * @param list<string> $errors
     */
    private function clean(string $text, array $errors, int $length): string
    {
        return $this->redactor->redact(str_replace($errors, self::REDACTED, $text), $length);
    }

    private function requestId(): string
    {
        $request = $this->requestStack->getMainRequest();

        return $request === null
            ? $this->runId
            : $request->attributes->getString(RequestIdListener::ATTRIBUTE);
    }

    private function traceId(): string
    {
        $header = $this->requestStack->getMainRequest()?->headers->get('traceparent') ?? '';

        return preg_match(self::TRACEPARENT, $header, $matches) === 1 ? $matches[1] : '';
    }
}
