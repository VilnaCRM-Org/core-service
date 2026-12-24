<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability\Formatter;

use App\Shared\Infrastructure\Observability\Collection\PrometheusSampleCollection;
use App\Shared\Infrastructure\Observability\Formatter\PrometheusTextFormatter;
use App\Shared\Infrastructure\Observability\ValueObject\PrometheusSample;
use App\Tests\Unit\UnitTestCase;

final class PrometheusTextFormatterTest extends UnitTestCase
{
    public function testWritesOneTypeLinePerNameAndEscapesLabelValues(): void
    {
        $samples = new PrometheusSampleCollection(
            new PrometheusSample('a_total', 'counter', ['x' => '1', 'y' => '2'], 3),
            new PrometheusSample('a_total', 'counter', ['x' => "q\"b\\n\n"], 4),
            new PrometheusSample('b', 'gauge', [], 0.5)
        );

        self::assertSame(
            <<<'TEXT'
            # TYPE a_total counter
            a_total{x="1",y="2"} 3
            a_total{x="q\"b\\n\n"} 4
            # TYPE b gauge
            b 0.5

            TEXT,
            (new PrometheusTextFormatter())->format($samples)
        );
    }

    public function testNoSamplesAreAnEmptyText(): void
    {
        self::assertSame('', (new PrometheusTextFormatter())->format(new PrometheusSampleCollection()));
    }
}
