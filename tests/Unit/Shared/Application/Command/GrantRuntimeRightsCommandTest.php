<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Command;

use App\Shared\Application\Command\GrantRuntimeRightsCommand;
use App\Shared\Infrastructure\Database\RuntimeRightsGranter;
use App\Tests\Unit\UnitTestCase;
use Closure;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class GrantRuntimeRightsCommandTest extends UnitTestCase
{
    public function testGrantsTheRightsOfTheLoginInOneTransaction(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('transactional')
            ->willReturnCallback(static fn (Closure $work) => $work($connection));
        $connection->expects(self::once())->method('executeQuery')
            ->with(self::stringContains('core.runtime_role'), ['core-service']);
        $connection->expects(self::once())->method('executeStatement')
            ->with(self::stringContains('GRANT %s ON %s TO %I'));
        $tester = new CommandTester(
            new GrantRuntimeRightsCommand(new RuntimeRightsGranter($connection))
        );

        self::assertSame(Command::SUCCESS, $tester->execute(['login' => 'core-service']));
        self::assertSame('The login core-service may read and write rows.', trim($tester->getDisplay()));
    }
}
