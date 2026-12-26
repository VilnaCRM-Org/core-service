<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer\Infrastructure;

use App\Core\Customer\Infrastructure\EventListener\CustomerAuditListener;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Tests\Support\TestTenant;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

final class CustomerAuditTest extends PinningTestCase
{
    private const string EMAIL = 'pinned@example.com';

    public function testEachWriteLeavesOneLineWithoutWhatWasWritten(): void
    {
        $logger = new BufferingLogger();
        self::getContainer()->get(EntityManagerInterface::class)->getEventManager()
            ->addEventListener([Events::onFlush, Events::postFlush], new CustomerAuditListener(
                $logger,
                new TokenStorage(),
                self::getContainer()->get(TenantIdResolverInterface::class)
            ));

        $customer = $this->givenCustomer();
        $customer->setInitials('Changed');
        $this->customers->save($customer);
        $this->customers->delete($customer);

        $lines = $logger->cleanLogs();
        self::assertSame(
            array_map($this->line(...), ['create', 'update', 'delete']),
            $lines
        );
        self::assertStringNotContainsString(self::EMAIL, json_encode($lines, JSON_THROW_ON_ERROR));
    }

    public function testTheServiceRegistersTheListener(): void
    {
        $events = self::getContainer()->get(EntityManagerInterface::class)->getEventManager();

        foreach ([Events::onFlush, Events::postFlush] as $event) {
            self::assertCount(1, array_filter(
                $events->getListeners($event),
                static fn (object $listener): bool => $listener instanceof CustomerAuditListener
            ));
        }
    }

    /**
     * @return array{string, string, array<string, string>}
     */
    private function line(string $operation): array
    {
        return ['notice', 'audit', [
            'operation' => $operation,
            'resource' => 'customer',
            'resource_id' => self::FIRST,
            'actor_id' => 'system',
            'tenant_id' => TestTenant::ID,
        ],
        ];
    }
}
