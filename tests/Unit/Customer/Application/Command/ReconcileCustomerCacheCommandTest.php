<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Application\Command;

use App\Core\Customer\Application\Command\ReconcileCustomerCacheCommand;
use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Repository\RecentCustomerRepositoryInterface;
use App\Core\Customer\Infrastructure\Resolver\CustomerCacheInvalidationTagResolver;
use App\Shared\Application\Command\CacheInvalidationCommand;
use App\Shared\Application\CommandHandler\CacheInvalidationCommandHandler;
use App\Shared\Application\Factory\CacheInvalidationCommandFactory;
use App\Shared\Application\Observability\Emitter\BusinessMetricsEmitterInterface;
use App\Shared\Application\Observability\Metric\BusinessMetric;
use App\Shared\Infrastructure\Cache\CacheKeyBuilder;
use App\Tests\Unit\UnitTestCase;
use DateTimeImmutable;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ReconcileCustomerCacheCommandTest extends UnitTestCase
{
    /** @var list<list<string>> */
    private array $invalidated = [];

    /** @var list<array{string, float|int, array<string, string>}> */
    private array $metrics = [];
    private ?DateTimeImmutable $since = null;

    public function testInvalidatesTheReferenceDataAndEachChangedCustomer(): void
    {
        $tester = $this->tester(true, true, true);

        self::assertSame(Command::SUCCESS, $tester->execute([]));

        $hash = new CacheKeyBuilder();
        self::assertSame([
            ['customer.reference'],
            ['customer.id-1', 'customer.email.' . $hash->hashEmail('1@example.com'), 'customer.collection'],
            ['customer.id-2', 'customer.email.' . $hash->hashEmail('2@example.com'), 'customer.collection'],
        ], $this->invalidated);
        self::assertStringContainsString('entries of 2 customer(s)', $tester->getDisplay());
    }

    public function testLooksBackFifteenMinutes(): void
    {
        $this->tester(true, true, true)->execute([]);

        self::assertSame('2026-12-25 11:45:00', $this->since?->format('Y-m-d H:i:s'));
    }

    public function testCountsTheRunAndTheCustomers(): void
    {
        $this->tester(true, true, true)->execute([]);

        $dimensions = ['Endpoint' => 'Cache', 'Operation' => 'reconcile'];
        self::assertSame([
            ['CacheReconcileRuns', 1, $dimensions],
            ['CacheReconcileInvalidations', 2, $dimensions],
        ], $this->metrics);
    }

    public function testARunThatCannotReachTheCacheAtFirstFails(): void
    {
        self::assertSame(Command::FAILURE, $this->tester(false)->execute([]));

        self::assertCount(1, $this->invalidated);
        self::assertSame([], $this->metrics);
    }

    public function testARunThatLosesTheCacheOnTheWayFails(): void
    {
        self::assertSame(Command::FAILURE, $this->tester(true, false)->execute([]));

        self::assertCount(2, $this->invalidated);
        self::assertSame([], $this->metrics);
    }

    private function tester(bool ...$answers): CommandTester
    {
        return new CommandTester(new ReconcileCustomerCacheCommand(
            $this->customers(),
            new CustomerCacheInvalidationTagResolver(new CacheKeyBuilder()),
            new CacheInvalidationCommandFactory(),
            $this->handler($answers),
            $this->metricsEmitter(),
            new MockClock('2026-12-25 12:00:00 UTC')
        ));
    }

    private function customers(): RecentCustomerRepositoryInterface
    {
        $repository = $this->createMock(RecentCustomerRepositoryInterface::class);
        $repository->method('findUpdatedSince')->willReturnCallback(
            function (DateTimeImmutable $since): iterable {
                $this->since = $since;

                return [$this->customer('1'), $this->customer('2')];
            }
        );

        return $repository;
    }

    /**
     * @param array<int, bool> $answers
     */
    private function handler(array $answers): CacheInvalidationCommandHandler
    {
        $handler = $this->createMock(CacheInvalidationCommandHandler::class);
        $handler->method('tryHandle')->willReturnCallback(
            function (CacheInvalidationCommand $command) use (&$answers): bool {
                self::assertSame('customer', $command->context());
                $this->invalidated[] = iterator_to_array($command->tags());

                return (bool) array_shift($answers);
            }
        );

        return $handler;
    }

    private function metricsEmitter(): BusinessMetricsEmitterInterface
    {
        $emitter = $this->createMock(BusinessMetricsEmitterInterface::class);
        $emitter->method('emit')->willReturnCallback(function (BusinessMetric $metric): void {
            $dimensions = [];
            foreach ($metric->dimensions()->values() as $dimension) {
                $dimensions[$dimension->key()] = $dimension->value();
            }
            $this->metrics[] = [$metric->name(), $metric->value(), $dimensions];
        });

        return $emitter;
    }

    private function customer(string $number): Customer
    {
        $customer = $this->createMock(Customer::class);
        $customer->method('getUlid')->willReturn('id-' . $number);
        $customer->method('getEmail')->willReturn($number . '@example.com');

        return $customer;
    }
}
