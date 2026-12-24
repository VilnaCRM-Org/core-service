<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Database;

use App\Shared\Infrastructure\Database\LostConnectionConverter;
use App\Shared\Infrastructure\Factory\LostConnectionFactory;
use App\Tests\Unit\UnitTestCase;
use Doctrine\DBAL\Driver\API\PostgreSQL\ExceptionConverter;
use Doctrine\DBAL\Driver\PDO\Exception;
use Doctrine\DBAL\Exception\ConnectionLost;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Query;

final class LostConnectionConverterTest extends UnitTestCase
{
    /**
     * @dataProvider messages
     *
     * @param class-string<DriverException> $expected
     */
    public function testRecognisesALostConnection(string $message, string $expected): void
    {
        $exception = Exception::new(
            new \PDOException('SQLSTATE[HY000]: General error: 7 ' . $message)
        );
        $query = new Query('SELECT 1', [], []);

        $converted = (new LostConnectionConverter(
            new ExceptionConverter(),
            new LostConnectionFactory()
        ))->convert($exception, $query);

        self::assertSame($expected, $converted::class);
        self::assertSame($exception, $converted->getPrevious());
        self::assertSame($query, $converted->getQuery());
    }

    /**
     * @return iterable<string, array{string, class-string<DriverException>}>
     */
    public function messages(): iterable
    {
        yield 'TLS, end of file' => ['SSL SYSCALL error: EOF detected', ConnectionLost::class];
        yield 'TLS, protocol error' => [
            'SSL error: unexpected eof while reading',
            ConnectionLost::class,
        ];
        yield 'TLS, closed' => [
            'SSL connection has been closed unexpectedly',
            ConnectionLost::class,
        ];
        yield 'later query' => ['no connection to the server', ConnectionLost::class];
        yield 'read' => [
            'could not receive data from server: Connection reset by peer',
            ConnectionLost::class,
        ];
        yield 'write' => ['could not send data to server: Broken pipe', ConnectionLost::class];
        yield 'known to DBAL' => [
            'server closed the connection unexpectedly',
            ConnectionLost::class,
        ];
        yield 'another error' => ['ERROR: division by zero', DriverException::class];
    }
}
