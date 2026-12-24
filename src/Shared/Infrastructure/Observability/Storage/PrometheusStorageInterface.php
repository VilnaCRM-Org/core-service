<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\Storage;

use App\Shared\Infrastructure\Observability\Collection\PrometheusSampleCollection;
use App\Shared\Infrastructure\Observability\ValueObject\PrometheusSample;

interface PrometheusStorageInterface
{
    /**
     * Adds the value of a counter to its series, or replaces the value of a gauge.
     */
    public function record(PrometheusSample $sample): void;

    public function samples(): PrometheusSampleCollection;
}
