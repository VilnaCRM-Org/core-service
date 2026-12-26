<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Command;

use App\Shared\Application\Bus\Event\IdempotentExecutorInterface;
use App\Shared\Application\Command\PurgeProcessedMessagesCommand;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class PurgeProcessedMessagesCommandTest extends UnitTestCase
{
    public function testReportsTheNumberOfForgottenMessages(): void
    {
        $executor = $this->createMock(IdempotentExecutorInterface::class);
        $executor->expects(self::once())->method('purge')->willReturn(3);
        $tester = new CommandTester(new PurgeProcessedMessagesCommand($executor));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('Forgot 3 message(s).', $tester->getDisplay());
    }
}
