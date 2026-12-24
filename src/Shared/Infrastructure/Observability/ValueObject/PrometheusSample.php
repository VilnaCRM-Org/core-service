<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\ValueObject;

/**
 * One series of the Prometheus exposition format with its current value.
 */
final readonly class PrometheusSample
{
    public const COUNTER = 'counter';
    public const GAUGE = 'gauge';

    /**
     * @param array<string, string> $labels
     */
    public function __construct(
        private string $name,
        private string $type,
        private array $labels,
        private float|int $value
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function type(): string
    {
        return $this->type;
    }

    /**
     * @return array<string, string>
     */
    public function labels(): array
    {
        return $this->labels;
    }

    public function value(): float|int
    {
        return $this->value;
    }
}
