<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability\Storage;

use App\Shared\Infrastructure\Observability\Storage\ApcuPrometheusStorage;
use App\Shared\Infrastructure\Observability\ValueObject\PrometheusSample;
use App\Tests\Unit\UnitTestCase;

final class ApcuPrometheusStorageTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        apcu_clear_cache();
    }

    public function testCountersAddUpAndGaugesAreReplacedInSortedOrder(): void
    {
        $storage = new ApcuPrometheusStorage();
        $storage->record(new PrometheusSample('up', 'gauge', [], 1));
        $storage->record(new PrometheusSample('up', 'gauge', [], 0));
        $storage->record(new PrometheusSample('hits_total', 'counter', ['b' => '2', 'a' => '1'], 2));
        $storage->record(new PrometheusSample('hits_total', 'counter', ['a' => '1', 'b' => '2'], 3.0));
        $storage->record(new PrometheusSample('hits_total', 'counter', ['a' => '0'], 1));

        self::assertEquals([
            new PrometheusSample('hits_total', 'counter', ['a' => '0'], 1),
            new PrometheusSample('hits_total', 'counter', ['a' => '1', 'b' => '2'], 5),
            new PrometheusSample('up', 'gauge', [], 0),
        ], iterator_to_array($storage->samples()));
    }

    public function testOtherEntriesOfTheSharedMemoryAreNoSamples(): void
    {
        apcu_store('other', 1);
        apcu_store('x:core_service_metrics:', 1);

        self::assertSame([], iterator_to_array((new ApcuPrometheusStorage())->samples()));
    }

    public function testReadsManySeriesInTheOrderOfTheirLabels(): void
    {
        $storage = new ApcuPrometheusStorage();
        for ($i = 0; $i < 250; ++$i) {
            $storage->record(new PrometheusSample('n_total', 'counter', ['i' => sprintf('%03d', $i)], 1));
        }

        $values = array_map(
            static fn (PrometheusSample $sample): int => (int) $sample->labels()['i'],
            iterator_to_array($storage->samples())
        );
        self::assertSame(range(0, 249), $values);
    }
}
