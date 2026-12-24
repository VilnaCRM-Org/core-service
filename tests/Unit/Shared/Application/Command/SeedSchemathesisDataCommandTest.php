<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Command;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Entity\CustomerType;
use App\Shared\Application\Command\SchemathesisCustomerSeeder;
use App\Shared\Application\Command\SchemathesisCustomerStatusSeeder;
use App\Shared\Application\Command\SchemathesisCustomerTypeSeeder;
use App\Shared\Application\Command\SeedSchemathesisDataCommand;
use App\Shared\Infrastructure\Database\DatabaseCleaner;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

final class SeedSchemathesisDataCommandTest extends UnitTestCase
{
    private SchemathesisCustomerTypeSeeder $typeSeeder;
    private SchemathesisCustomerStatusSeeder $statusSeeder;
    private SchemathesisCustomerSeeder $customerSeeder;
    private DatabaseCleaner $databaseCleaner;
    private SeedSchemathesisDataCommand $command;

    protected function setUp(): void
    {
        parent::setUp();
        $this->typeSeeder = $this->createMock(SchemathesisCustomerTypeSeeder::class);
        $this->statusSeeder = $this->createMock(SchemathesisCustomerStatusSeeder::class);
        $this->customerSeeder = $this->createMock(SchemathesisCustomerSeeder::class);
        $this->databaseCleaner = $this->createMock(DatabaseCleaner::class);

        $this->command = $this->commandFor('test');
    }

    public function testRefusesToRunInProduction(): void
    {
        $this->databaseCleaner->expects($this->never())->method('truncate');
        $this->customerSeeder->expects($this->never())->method('seedCustomers');
        $tester = new CommandTester($this->commandFor('prod'));

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('cannot run in "prod"', $tester->getDisplay());
    }

    public function testExecuteSeedsData(): void
    {
        $input = $this->createMock(InputInterface::class);
        $output = $this->createMock(OutputInterface::class);

        $this->databaseCleaner
            ->expects($this->once())
            ->method('truncate')
            ->with(Customer::class, CustomerType::class, CustomerStatus::class);

        $types = ['default' => $this->createMock(CustomerType::class)];
        $statuses = ['default' => $this->createMock(CustomerStatus::class)];

        $this->typeSeeder
            ->expects($this->once())
            ->method('seedTypes')
            ->willReturn($types);

        $this->statusSeeder
            ->expects($this->once())
            ->method('seedStatuses')
            ->willReturn($statuses);

        $this->customerSeeder
            ->expects($this->once())
            ->method('seedCustomers')
            ->with($types, $statuses);

        $method = new \ReflectionMethod($this->command, 'execute');
        $result = $method->invoke($this->command, $input, $output);

        $this->assertEquals(0, $result);
    }

    private function commandFor(string $environment): SeedSchemathesisDataCommand
    {
        return new SeedSchemathesisDataCommand(
            $this->typeSeeder,
            $this->statusSeeder,
            $this->customerSeeder,
            $this->databaseCleaner,
            $environment
        );
    }
}
