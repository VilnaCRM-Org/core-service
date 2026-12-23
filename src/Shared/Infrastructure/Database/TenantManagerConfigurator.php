<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Database;

use App\Shared\Infrastructure\Filter\TenantFilterActivator;
use Doctrine\Bundle\DoctrineBundle\ManagerConfigurator;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Gives every new entity manager its tenant, also after a reset and in commands.
 *
 * The Doctrine manager configurator has no interface, only a configure() method.
 *
 * @psalm-suppress UnusedClass Decorates the Doctrine manager configurator.
 */
final readonly class TenantManagerConfigurator
{
    public function __construct(
        private ManagerConfigurator $inner,
        private TenantFilterActivator $activator
    ) {
    }

    public function configure(EntityManagerInterface $entityManager): void
    {
        $this->inner->configure($entityManager);
        $this->activator->activateIfResolved($entityManager);
    }
}
