<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\Common\DataFixtures\Purger\MongoDBPurger;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The only place in the integration suite that knows which storage is behind
 * the repositories, so the pinning tests stay storage-agnostic.
 */
final readonly class PersistencePurger
{
    public function purge(ContainerInterface $container): void
    {
        $this->clear($container);

        (new MongoDBPurger(
            $container->get('doctrine_mongodb.odm.document_manager')
        ))->purge();
    }

    /**
     * Detach every managed object, so the next read comes from the storage.
     */
    public function clear(ContainerInterface $container): void
    {
        $container->get('doctrine_mongodb.odm.document_manager')->clear();
    }
}
