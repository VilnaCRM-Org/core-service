<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event;

use App\Shared\Application\Bus\Event\IdempotentExecutorInterface;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Infrastructure\DoctrineType\TenantIdDbalType;
use App\Shared\Infrastructure\Factory\MessageInProgressExceptionFactory;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Factory\UuidFactory;
use Throwable;

/**
 * Remembers in PostgreSQL which handler has finished which message.
 *
 * A delivery first claims the message with one statement, so of two deliveries at the same time only
 * one runs the effect. A claim ends after the lease: then the process that made it is gone, and the
 * next delivery takes over. The token keeps a process that was only slow from ending the claim of
 * its successor.
 */
final readonly class IdempotentExecutor implements IdempotentExecutorInterface
{
    private const CLAIM = <<<'SQL'
        INSERT INTO processed_messages (tenant_id, message_id, handler, claim_token, claimed_at)
        VALUES (:tenant_id, :message_id, :handler, :claim_token, CURRENT_TIMESTAMP)
        ON CONFLICT (tenant_id, message_id, handler) DO UPDATE
        SET claim_token = EXCLUDED.claim_token, claimed_at = EXCLUDED.claimed_at
        WHERE processed_messages.processed_at IS NULL
            AND processed_messages.claimed_at < CURRENT_TIMESTAMP - INTERVAL '120 seconds'
        SQL;

    private const IS_FINISHED = <<<'SQL'
        SELECT 1 FROM processed_messages
        WHERE tenant_id = :tenant_id AND message_id = :message_id AND handler = :handler
            AND processed_at IS NOT NULL
        SQL;

    private const FINISH = <<<'SQL'
        UPDATE processed_messages SET processed_at = CURRENT_TIMESTAMP
        WHERE tenant_id = :tenant_id AND message_id = :message_id AND handler = :handler
            AND claim_token = :claim_token
        SQL;

    private const RELEASE = <<<'SQL'
        DELETE FROM processed_messages
        WHERE tenant_id = :tenant_id AND message_id = :message_id AND handler = :handler
            AND claim_token = :claim_token AND processed_at IS NULL
        SQL;

    private const PURGE = <<<'SQL'
        DELETE FROM processed_messages
        WHERE tenant_id = :tenant_id
            AND claimed_at < CURRENT_TIMESTAMP - INTERVAL '14 days'
        SQL;

    public function __construct(
        private Connection $connection,
        private TenantIdResolverInterface $tenantIdResolver,
        private UuidFactory $uuidFactory,
        private MessageInProgressExceptionFactory $exceptionFactory,
        private string $transportDsn
    ) {
    }

    public function execute(string $messageId, string $handler, callable $effect): void
    {
        // Every other transport hands a message over once, inside the request.
        if (! str_starts_with($this->transportDsn, 'kafka://')) {
            $effect();

            return;
        }

        $this->executeOnce($messageId, $handler, $effect);
    }

    public function purge(): int
    {
        return $this->run(self::PURGE, ['tenant_id' => $this->tenantIdResolver->resolve()]);
    }

    /**
     * @param callable(): void $effect
     */
    private function executeOnce(string $messageId, string $handler, callable $effect): void
    {
        $key = [
            'tenant_id' => $this->tenantIdResolver->resolve(),
            'message_id' => $messageId,
            'handler' => $handler,
        ];
        $claim = [...$key, 'claim_token' => (string) $this->uuidFactory->create()];

        if ($this->run(self::CLAIM, $claim) === 1) {
            $this->runClaimed($claim, $effect);

            return;
        }

        if ($this->connection->fetchOne(self::IS_FINISHED, $key, $this->types()) === false) {
            throw $this->exceptionFactory->create();
        }
    }

    /**
     * @param array<string, string|object> $claim
     * @param callable(): void $effect
     */
    private function runClaimed(array $claim, callable $effect): void
    {
        try {
            $effect();
        } catch (Throwable $exception) {
            $this->run(self::RELEASE, $claim);

            throw $exception;
        }

        $this->run(self::FINISH, $claim);
    }

    /**
     * @param array<string, string|object> $parameters
     */
    private function run(string $sql, array $parameters): int
    {
        return (int) $this->connection->executeStatement($sql, $parameters, $this->types());
    }

    /**
     * @return array<string, string>
     */
    private function types(): array
    {
        return ['tenant_id' => TenantIdDbalType::NAME];
    }
}
