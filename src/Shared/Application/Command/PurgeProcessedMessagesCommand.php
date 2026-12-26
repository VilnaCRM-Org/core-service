<?php

declare(strict_types=1);

namespace App\Shared\Application\Command;

use App\Shared\Application\Bus\Event\IdempotentExecutorInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/**
 * Forgets the handled messages that no topic can deliver again (deploy/kafka/topics.yaml).
 *
 * The fixed start keeps the time of day: a worker that restarts every hour never waits a whole day.
 */
#[AsCommand(
    name: 'app:idempotency:purge',
    description: 'Forget the messages that were handled more than 14 days ago.',
)]
#[AsPeriodicTask('1 day', from: '2026-01-01 03:17 UTC')]
final class PurgeProcessedMessagesCommand extends Command
{
    public function __construct(private readonly IdempotentExecutorInterface $executor)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf('Forgot %d message(s).', $this->executor->purge()));

        return Command::SUCCESS;
    }
}
