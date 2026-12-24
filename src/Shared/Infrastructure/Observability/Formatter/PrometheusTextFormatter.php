<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\Formatter;

use App\Shared\Infrastructure\Observability\Collection\PrometheusSampleCollection;
use App\Shared\Infrastructure\Observability\ValueObject\PrometheusSample;

/**
 * Renders samples in the Prometheus text exposition format 0.0.4. The samples of one name
 * must follow each other, as the storage returns them.
 */
final readonly class PrometheusTextFormatter
{
    public const CONTENT_TYPE = 'text/plain; version=0.0.4; charset=utf-8';

    private const ESCAPES = ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n'];

    public function format(PrometheusSampleCollection $samples): string
    {
        $text = '';
        $current = null;
        foreach ($samples as $sample) {
            if ($sample->name() !== $current) {
                $current = $sample->name();
                $text .= sprintf("# TYPE %s %s\n", $current, $sample->type());
            }

            $text .= $this->line($sample);
        }

        return $text;
    }

    private function line(PrometheusSample $sample): string
    {
        $labels = [];
        foreach ($sample->labels() as $label => $value) {
            $labels[] = sprintf('%s="%s"', $label, strtr($value, self::ESCAPES));
        }

        return sprintf(
            "%s%s %s\n",
            $sample->name(),
            $labels === [] ? '' : '{' . implode(',', $labels) . '}',
            $sample->value()
        );
    }
}
