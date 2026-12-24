<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Factory;

use App\Shared\Infrastructure\Database\LostConnectionConverter;
use App\Shared\Infrastructure\Database\LostConnectionDriverMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\API\ExceptionConverter;
use Doctrine\DBAL\Driver\Exception;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Exception\ConnectionLost;
use Doctrine\DBAL\Query;

/**
 * Wraps the driver of each connection, so that DBAL drops a dead one. See LostConnectionConverter.
 */
final readonly class LostConnectionFactory implements Middleware
{
    public function wrap(Driver $driver): Driver
    {
        return new LostConnectionDriverMiddleware($driver, $this);
    }

    public function createConverter(ExceptionConverter $inner): ExceptionConverter
    {
        return new LostConnectionConverter($inner, $this);
    }

    public function createException(Exception $exception, ?Query $query): ConnectionLost
    {
        return new ConnectionLost($exception, $query);
    }
}
