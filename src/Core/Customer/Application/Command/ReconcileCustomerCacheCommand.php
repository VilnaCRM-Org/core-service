<?php

declare(strict_types=1);

namespace App\Core\Customer\Application\Command;

use App\Core\Customer\Domain\Repository\RecentCustomerRepositoryInterface;
use App\Core\Customer\Infrastructure\Collection\CustomerCachePolicyCollection;
use App\Core\Customer\Infrastructure\Resolver\CustomerCacheInvalidationTagResolver;
use App\Shared\Application\CommandHandler\CacheInvalidationCommandHandler;
use App\Shared\Application\DTO\CacheInvalidationTagSet;
use App\Shared\Application\Factory\CacheInvalidationCommandFactory;
use App\Shared\Application\Observability\Emitter\BusinessMetricsEmitterInterface;
use App\Shared\Application\Observability\Metric\CacheReconcileInvalidationsMetric;
use App\Shared\Application\Observability\Metric\CacheReconcileRunsMetric;
use App\Shared\Infrastructure\Collection\CacheRefreshCommandCollection;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/**
 * Removes the cache entries of every customer that changed in the last 15 minutes, and those of the
 * types and statuses.
 *
 * Each write does this already. The sweep repairs what a write could not do, because its process
 * ended after the commit or the cache did not answer. It cannot see a deleted customer, nor the old
 * e-mail address of a changed one: those entries end with their lifetime.
 */
#[AsCommand(
    name: 'app:cache:reconcile',
    description: 'Remove the cache entries of the customers that changed recently.',
)]
#[AsPeriodicTask('5 minutes')]
final class ReconcileCustomerCacheCommand extends Command
{
    private const WINDOW = '-15 minutes';

    public function __construct(
        private readonly RecentCustomerRepositoryInterface $customers,
        private readonly CustomerCacheInvalidationTagResolver $tagResolver,
        private readonly CacheInvalidationCommandFactory $commandFactory,
        private readonly CacheInvalidationCommandHandler $invalidationHandler,
        private readonly BusinessMetricsEmitterInterface $metricsEmitter,
        private readonly ClockInterface $clock
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (! $this->invalidate('customer.reference')) {
            return Command::FAILURE;
        }

        $changed = 0;
        $since = $this->clock->now()->modify(self::WINDOW);
        foreach ($this->customers->findUpdatedSince($since) as $customer) {
            $tags = $this->tagResolver->resolveForCustomerIdentifiers(
                $customer->getUlid(),
                $customer->getEmail()
            );
            if (! $this->invalidate(...$tags)) {
                return Command::FAILURE;
            }
            ++$changed;
        }

        $this->report($changed, $output);

        return Command::SUCCESS;
    }

    private function invalidate(string ...$tags): bool
    {
        return $this->invalidationHandler->tryHandle($this->commandFactory->create(
            CustomerCachePolicyCollection::CONTEXT,
            'reconcile',
            'reconcile',
            new CacheInvalidationTagSet(...$tags),
            new CacheRefreshCommandCollection()
        ));
    }

    private function report(int $changed, OutputInterface $output): void
    {
        $this->metricsEmitter->emit(new CacheReconcileRunsMetric());
        $this->metricsEmitter->emit(new CacheReconcileInvalidationsMetric($changed));
        $output->writeln(sprintf('Removed the cache entries of %d customer(s).', $changed));
    }
}
