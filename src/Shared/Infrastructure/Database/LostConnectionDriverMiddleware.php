<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Database;

use App\Shared\Infrastructure\Factory\LostConnectionFactory;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\API\ExceptionConverter;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

final class LostConnectionDriverMiddleware extends AbstractDriverMiddleware
{
    public function __construct(Driver $driver, private readonly LostConnectionFactory $factory)
    {
        parent::__construct($driver);
    }

    public function getExceptionConverter(): ExceptionConverter
    {
        return $this->factory->createConverter(parent::getExceptionConverter());
    }
}
