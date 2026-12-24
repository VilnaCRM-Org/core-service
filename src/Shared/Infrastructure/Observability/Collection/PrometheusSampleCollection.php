<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\Collection;

use App\Shared\Infrastructure\Observability\ValueObject\PrometheusSample;
use ArrayIterator;
use IteratorAggregate;
use Traversable;

/**
 * @implements IteratorAggregate<int, PrometheusSample>
 */
final readonly class PrometheusSampleCollection implements IteratorAggregate
{
    /** @var array<int, PrometheusSample> */
    private array $samples;

    public function __construct(PrometheusSample ...$samples)
    {
        $this->samples = $samples;
    }

    /**
     * @return Traversable<int, PrometheusSample>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->samples);
    }
}
