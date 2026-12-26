<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event;

use App\Shared\Application\Exception\MessageInProgressException;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\ValueObject\TenantId;
use App\Shared\Infrastructure\Bus\Event\IdempotentExecutor;
use App\Shared\Infrastructure\Factory\MessageInProgressExceptionFactory;
use App\Tests\Unit\UnitTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\MockObject\MockObject;
use RuntimeException;
use Symfony\Component\Uid\Factory\UuidFactory;
use Symfony\Component\Uid\Uuid;

/**
 * The statements themselves run in tests/Integration/Shared/IdempotentExecutorTest.php.
 */
final class IdempotentExecutorTest extends UnitTestCase
{
    private Connection&MockObject $connection;

    /** @var list<array{string, array<string, string|object>, array<string, string>}> */
    private array $statements = [];
    private int $runs = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->createMock(Connection::class);
    }

    public function testClaimsThenRunsThenFinishes(): void
    {
        $this->claimSucceeds(1);
        $this->connection->expects(self::never())->method('fetchOne');

        $this->executor()->execute('message', 'handler', $this->effect(...));

        self::assertSame(1, $this->runs);
        self::assertSame(['INSERT', 'UPDATE'], $this->verbs());
        [$claim, $finish] = $this->statements;
        self::assertSame('message', $claim[1]['message_id']);
        self::assertSame('handler', $claim[1]['handler']);
        self::assertInstanceOf(TenantId::class, $claim[1]['tenant_id']);
        self::assertIsString($claim[1]['claim_token']);
        self::assertTrue(Uuid::isValid($claim[1]['claim_token']));
        self::assertSame(['tenant_id' => 'tenant_id'], $claim[2]);
        self::assertSame($claim[1], $finish[1]);
    }

    public function testReleasesTheClaimOfAFailedEffect(): void
    {
        $this->claimSucceeds(1);
        $failure = new RuntimeException('failed');

        try {
            $this->executor()->execute('message', 'handler', static fn () => throw $failure);
            self::fail('The failure was lost.');
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }

        self::assertSame(['INSERT', 'DELETE'], $this->verbs());
    }

    public function testSkipsAFinishedMessage(): void
    {
        $this->claimSucceeds(0);
        $this->connection->method('fetchOne')->willReturn(1);

        $this->executor()->execute('message', 'handler', $this->effect(...));

        self::assertSame(0, $this->runs);
        self::assertSame(['INSERT'], $this->verbs());
    }

    public function testReportsAMessageInProgress(): void
    {
        $this->claimSucceeds(0);
        $this->connection->method('fetchOne')->willReturn(false);

        $this->expectException(MessageInProgressException::class);
        $this->expectExceptionMessage('Another delivery of this message is in progress.');

        $this->executor()->execute('message', 'handler', $this->effect(...));
    }

    public function testOnlyRunsTheEffectWithoutKafka(): void
    {
        $this->claimSucceeds(1);

        $this->executor('sync://')->execute('message', 'handler', $this->effect(...));

        self::assertSame(1, $this->runs);
        self::assertSame([], $this->statements);
    }

    public function testForgetsTheOldMessagesOfTheTenant(): void
    {
        $this->claimSucceeds(3);

        self::assertSame(3, $this->executor()->purge());
        self::assertSame(['DELETE'], $this->verbs());
        self::assertSame(['tenant_id'], array_keys($this->statements[0][1]));
        self::assertSame(['tenant_id' => 'tenant_id'], $this->statements[0][2]);
    }

    private function claimSucceeds(int $rows): void
    {
        $this->connection->method('executeStatement')->willReturnCallback(
            function (string $sql, array $parameters, array $types) use ($rows): int {
                $this->statements[] = [$sql, $parameters, $types];

                return $rows;
            }
        );
    }

    /**
     * @return list<string>
     */
    private function verbs(): array
    {
        return array_map(
            static fn (array $statement): string => strtok($statement[0], ' '),
            $this->statements
        );
    }

    private function effect(): void
    {
        ++$this->runs;
    }

    private function executor(string $dsn = 'kafka://core.events.v1'): IdempotentExecutor
    {
        $tenant = $this->createMock(TenantIdResolverInterface::class);
        $tenant->method('resolve')->willReturn(new TenantId((string) $this->faker->ulid()));

        return new IdempotentExecutor(
            $this->connection,
            $tenant,
            new UuidFactory(),
            new MessageInProgressExceptionFactory(),
            $dsn
        );
    }
}
