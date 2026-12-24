<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Database;

use App\Shared\Infrastructure\Factory\LostConnectionFactory;
use Doctrine\DBAL\Driver\API\ExceptionConverter;
use Doctrine\DBAL\Driver\Exception;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Query;

/**
 * Recognises a lost connection to PostgreSQL that DBAL does not know.
 *
 * DBAL drops a connection only after a ConnectionLost, so the next query connects again. It misses
 * the texts of libpq for a TLS connection: a worker would keep the dead connection and fail.
 */
final readonly class LostConnectionConverter implements ExceptionConverter
{
    private const TEXTS = [
        'SSL SYSCALL error',
        'SSL error:',
        'SSL connection has been closed',
        'no connection to the server',
        'could not receive data from server',
        'could not send data to server',
    ];

    public function __construct(
        private ExceptionConverter $inner,
        private LostConnectionFactory $factory
    ) {
    }

    public function convert(Exception $exception, ?Query $query): DriverException
    {
        foreach (self::TEXTS as $text) {
            if (str_contains($exception->getMessage(), $text)) {
                return $this->factory->createException($exception, $query);
            }
        }

        return $this->inner->convert($exception, $query);
    }
}
