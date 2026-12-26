<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Infrastructure\EventListener;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Infrastructure\EventListener\CustomerAuditListener;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\ValueObject\TenantId;
use App\Shared\Domain\ValueObject\Ulid;
use App\Tests\Unit\UnitTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use Psr\Log\LoggerInterface;
use stdClass;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class CustomerAuditListenerTest extends UnitTestCase
{
    private const string TENANT = '01JKX8XGHV0000000000000000';

    /** @var list<array{string, array<string, string>}> */
    private array $lines = [];
    private TokenStorage $tokenStorage;
    private CustomerAuditListener $listener;

    protected function setUp(): void
    {
        parent::setUp();

        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('notice')->willReturnCallback(
            function (string $message, array $context): void {
                $this->lines[] = [$message, $context];
            }
        );
        $tenant = $this->createMock(TenantIdResolverInterface::class);
        $tenant->method('resolve')->willReturn(new TenantId(self::TENANT));
        $this->tokenStorage = new TokenStorage();
        $this->listener = new CustomerAuditListener($logger, $this->tokenStorage, $tenant);
    }

    public function testLogsEachChangeAfterTheWrite(): void
    {
        $this->tokenStorage->setToken(
            new UsernamePasswordToken(new InMemoryUser('actor-1', null), 'main')
        );
        $customer = $this->createMock(Customer::class);
        $customer->method('getUlid')->willReturn('id-1');
        $type = new CustomerType('Secret type', new Ulid('01JKX8XGHVDZ46MWYMZT94YER4'));
        $status = new CustomerStatus('Secret status', new Ulid('01JKX8XGHVDZ46MWYMZT94YER5'));

        $this->listener->onFlush($this->flush([new stdClass(), $customer], [$type], [$status]));
        self::assertSame([], $this->lines);
        $this->listener->postFlush();

        self::assertSame([
            $this->line('create', 'customer', 'id-1', 'actor-1'),
            $this->line('update', 'customer_type', '01JKX8XGHVDZ46MWYMZT94YER4', 'actor-1'),
            $this->line('delete', 'customer_status', '01JKX8XGHVDZ46MWYMZT94YER5', 'actor-1'),
        ], $this->lines);
    }

    public function testNamesTheSystemWithoutAUser(): void
    {
        $type = new CustomerType('Type', new Ulid('01JKX8XGHVDZ46MWYMZT94YER4'));

        $this->listener->onFlush($this->flush([$type], [], []));
        $this->listener->postFlush();

        self::assertSame(
            [$this->line('create', 'customer_type', '01JKX8XGHVDZ46MWYMZT94YER4', 'system')],
            $this->lines
        );
    }

    public function testLogsAChangeOnce(): void
    {
        $type = new CustomerType('Type', new Ulid('01JKX8XGHVDZ46MWYMZT94YER4'));

        $this->listener->onFlush($this->flush([$type], [], []));
        $this->listener->postFlush();
        $this->listener->postFlush();

        self::assertCount(1, $this->lines);
    }

    public function testForgetsTheChangesOfAFailedWrite(): void
    {
        $type = new CustomerType('Type', new Ulid('01JKX8XGHVDZ46MWYMZT94YER4'));

        $this->listener->onFlush($this->flush([$type], [], []));
        $this->listener->onFlush($this->flush([], [], []));
        $this->listener->postFlush();

        self::assertSame([], $this->lines);
    }

    /**
     * @return array{string, array<string, string>}
     */
    private function line(string $operation, string $resource, string $id, string $actor): array
    {
        return ['audit', [
            'operation' => $operation,
            'resource' => $resource,
            'resource_id' => $id,
            'actor_id' => $actor,
            'tenant_id' => self::TENANT,
        ],
        ];
    }

    /**
     * @param array<int, object> $created
     * @param array<int, object> $updated
     * @param array<int, object> $deleted
     */
    private function flush(array $created, array $updated, array $deleted): OnFlushEventArgs
    {
        $unitOfWork = $this->createMock(UnitOfWork::class);
        $unitOfWork->method('getScheduledEntityInsertions')->willReturn($created);
        $unitOfWork->method('getScheduledEntityUpdates')->willReturn($updated);
        $unitOfWork->method('getScheduledEntityDeletions')->willReturn($deleted);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->method('getUnitOfWork')->willReturn($unitOfWork);

        return new OnFlushEventArgs($manager);
    }
}
