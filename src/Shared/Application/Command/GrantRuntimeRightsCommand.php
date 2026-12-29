<?php

declare(strict_types=1);

namespace App\Shared\Application\Command;

use App\Shared\Infrastructure\Database\RuntimeRightsGranter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The migration Job runs it after the migrations, with the login that owns the tables.
 */
#[AsCommand(
    name: 'app:database:grant-runtime-rights',
    description: 'Let the login of the running service read and write the rows of every table.',
)]
final class GrantRuntimeRightsCommand extends Command
{
    public function __construct(private readonly RuntimeRightsGranter $granter)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('login', InputArgument::REQUIRED, 'The login of the running service.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $login = $input->getArgument('login');
        $this->granter->grant($login);
        $output->writeln(sprintf('The login %s may read and write rows.', $login));

        return Command::SUCCESS;
    }
}
