<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Remembers the queries that Doctrine sends while it records.
 */
final class SqlRecorder extends AbstractLogger
{
    private bool $records = false;

    /** @var list<array{sql: string, params: array<int, string|int|bool|null>}> */
    private array $queries = [];

    public function start(): void
    {
        $this->queries = [];
        $this->records = true;
    }

    /**
     * @return list<array{sql: string, params: array<int, string|int|bool|null>}>
     */
    public function stop(): array
    {
        $this->records = false;

        return $this->queries;
    }

    /**
     * @param array<string, string|array<int, string|int|bool|null>> $context
     */
    public function log(
        mixed $level,
        string|Stringable $message,
        array $context = []
    ): void {
        if ($this->records && isset($context['sql'])) {
            $this->queries[] = [
                'sql' => $context['sql'],
                'params' => $context['params'] ?? [],
            ];
        }
    }
}
