<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Shared\Application\Exception\MessageInProgressException;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Infrastructure\Bus\Event\IdempotentExecutor;
use App\Shared\Infrastructure\Factory\MessageInProgressExceptionFactory;
use Doctrine\DBAL\Connection;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Factory\UuidFactory;
use Symfony\Component\Uid\Uuid;

final class IdempotentExecutorTest extends KernelTestCase
{
    private Connection $connection;
    private string $messageId;
    private int $runs = 0;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $this->connection = self::getContainer()->get(Connection::class);
        $this->messageId = (string) Uuid::v7();
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement(
            'DELETE FROM processed_messages WHERE message_id = ?',
            [$this->messageId]
        );
        parent::tearDown();
    }

    public function testRunsTheEffectOnceForEachHandler(): void
    {
        $executor = $this->executor();

        $executor->execute($this->messageId, 'first', $this->effect(...));
        $executor->execute($this->messageId, 'first', $this->effect(...));
        $executor->execute($this->messageId, 'second', $this->effect(...));

        self::assertSame(2, $this->runs);
    }

    public function testAFailedEffectCanRunAgain(): void
    {
        $executor = $this->executor();
        $failure = new RuntimeException('failed');

        try {
            $executor->execute($this->messageId, 'first', static fn () => throw $failure);
            self::fail('The failure was lost.');
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }
        $executor->execute($this->messageId, 'first', $this->effect(...));

        self::assertSame(1, $this->runs);
    }

    public function testASecondDeliveryWaitsWhileTheFirstRuns(): void
    {
        $executor = $this->executor();
        $this->expectException(MessageInProgressException::class);

        $executor->execute($this->messageId, 'first', function () use ($executor): void {
            $this->expireClaim('119 seconds');
            $executor->execute($this->messageId, 'first', $this->effect(...));
        });
    }

    public function testANewDeliveryTakesOverFromAProcessThatIsGone(): void
    {
        $executor = $this->executor();

        $executor->execute($this->messageId, 'first', function () use ($executor): void {
            $this->expireClaim('121 seconds');
            $executor->execute($this->messageId, 'first', $this->effect(...));
        });
        $executor->execute($this->messageId, 'first', $this->effect(...));

        self::assertSame(1, $this->runs);
    }

    public function testASlowProcessDoesNotEndTheClaimOfItsSuccessor(): void
    {
        $executor = $this->executor();

        $executor->execute($this->messageId, 'first', function (): void {
            $this->connection->executeStatement(
                'UPDATE processed_messages SET claim_token = ? WHERE message_id = ?',
                [(string) Uuid::v4(), $this->messageId]
            );
        });

        self::assertNull($this->connection->fetchOne(
            'SELECT processed_at FROM processed_messages WHERE message_id = ?',
            [$this->messageId]
        ));
    }

    public function testRemembersNothingWithoutABroker(): void
    {
        $executor = $this->executor('sync://');

        $executor->execute($this->messageId, 'first', $this->effect(...));
        $executor->execute($this->messageId, 'first', $this->effect(...));

        self::assertSame(2, $this->runs);
        self::assertSame(0, $this->connection->fetchOne(
            'SELECT count(*) FROM processed_messages WHERE message_id = ?',
            [$this->messageId]
        ));
    }

    public function testForgetsAMessageAfterFourteenDays(): void
    {
        $executor = $this->executor();
        $executor->execute($this->messageId, 'first', $this->effect(...));

        $this->expireClaim('13 days');
        $executor->purge();
        self::assertSame(1, $this->rememberedMessages());

        $this->expireClaim('15 days');
        $executor->purge();
        self::assertSame(0, $this->rememberedMessages());
    }

    private function rememberedMessages(): int
    {
        return $this->connection->fetchOne(
            'SELECT count(*) FROM processed_messages WHERE message_id = ?',
            [$this->messageId]
        );
    }

    private function effect(): void
    {
        ++$this->runs;
    }

    private function expireClaim(string $age): void
    {
        $this->connection->executeStatement(
            'UPDATE processed_messages SET claimed_at = CURRENT_TIMESTAMP - CAST(? AS INTERVAL) WHERE message_id = ?',
            [$age, $this->messageId]
        );
    }

    private function executor(string $dsn = 'kafka://core.events.v1'): IdempotentExecutor
    {
        return new IdempotentExecutor(
            $this->connection,
            self::getContainer()->get(TenantIdResolverInterface::class),
            new UuidFactory(),
            new MessageInProgressExceptionFactory(),
            $dsn
        );
    }
}
