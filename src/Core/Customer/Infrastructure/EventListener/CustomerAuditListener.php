<?php

declare(strict_types=1);

namespace App\Core\Customer\Infrastructure\EventListener;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Entity\CustomerType;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Logs who changed which customer, type or status, and never what was written.
 *
 * It collects the changes before the write and logs them after it, so a failed write leaves no line.
 */
final class CustomerAuditListener
{
    private const RESOURCES = [
        Customer::class => 'customer',
        CustomerStatus::class => 'customer_status',
        CustomerType::class => 'customer_type',
    ];

    /** @var list<array{operation: string, resource: string, resource_id: string}> */
    private array $changes = [];

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly TenantIdResolverInterface $tenantIdResolver
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $this->changes = [];
        $unitOfWork = $args->getObjectManager()->getUnitOfWork();

        $this->collect('create', $unitOfWork->getScheduledEntityInsertions());
        $this->collect('update', $unitOfWork->getScheduledEntityUpdates());
        $this->collect('delete', $unitOfWork->getScheduledEntityDeletions());
    }

    public function postFlush(): void
    {
        $changes = $this->changes;
        $this->changes = [];

        foreach ($changes as $change) {
            $this->logger->notice('audit', [
                'operation' => $change['operation'],
                'resource' => $change['resource'],
                'resource_id' => $change['resource_id'],
                'actor_id' => $this->tokenStorage->getToken()?->getUserIdentifier() ?? 'system',
                'tenant_id' => (string) $this->tenantIdResolver->resolve(),
            ]);
        }
    }

    /**
     * @param array<int, object> $entities
     */
    private function collect(string $operation, array $entities): void
    {
        foreach ($entities as $entity) {
            foreach (self::RESOURCES as $class => $resource) {
                if ($entity instanceof $class) {
                    $this->changes[] = [
                        'operation' => $operation,
                        'resource' => $resource,
                        'resource_id' => $entity->getUlid(),
                    ];
                }
            }
        }
    }
}
