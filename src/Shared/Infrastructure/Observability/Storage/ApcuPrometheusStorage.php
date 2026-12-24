<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\Storage;

use APCUIterator;
use App\Shared\Infrastructure\Observability\Collection\PrometheusSampleCollection;
use App\Shared\Infrastructure\Observability\ValueObject\PrometheusSample;

/**
 * Keeps the series in the shared memory of the web server process.
 *
 * All PHP threads of a pod share it, and a scrape of any thread sees the sum. A restart
 * starts from zero, which Prometheus handles as a counter reset.
 */
final readonly class ApcuPrometheusStorage implements PrometheusStorageInterface
{
    private const PREFIX = 'core_service_metrics:';

    public function record(PrometheusSample $sample): void
    {
        $labels = $sample->labels();
        ksort($labels);
        $key = self::PREFIX . json_encode(
            [$sample->name(), $sample->type(), $labels],
            JSON_THROW_ON_ERROR
        );

        if ($sample->type() === PrometheusSample::COUNTER) {
            apcu_inc($key, (int) $sample->value());

            return;
        }

        apcu_store($key, $sample->value());
    }

    public function samples(): PrometheusSampleCollection
    {
        $values = [];
        $entries = new APCUIterator(
            sprintf('/^%s/', self::PREFIX),
            APC_ITER_KEY | APC_ITER_VALUE
        );
        foreach ($entries as $key => $entry) {
            $values[$key] = $entry['value'];
        }
        ksort($values);

        return new PrometheusSampleCollection(...array_map(
            $this->sample(...),
            array_keys($values),
            $values
        ));
    }

    private function sample(string $key, float|int $value): PrometheusSample
    {
        [$name, $type, $labels] = json_decode(
            substr($key, strlen(self::PREFIX)),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        return new PrometheusSample($name, $type, $labels, $value);
    }
}
