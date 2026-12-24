<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Database;

use App\Shared\Infrastructure\Factory\LostConnectionFactory;
use App\Tests\Unit\UnitTestCase;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\API\ExceptionConverter;
use Doctrine\DBAL\Driver\PDO\Exception;
use Doctrine\DBAL\Exception\ConnectionLost;
use Doctrine\DBAL\Exception\DriverException;

final class LostConnectionDriverMiddlewareTest extends UnitTestCase
{
    public function testTheDriverRecognisesALostConnection(): void
    {
        $driver = $this->createMock(Driver::class);
        $converter = $this->createMock(ExceptionConverter::class);
        $driver->method('getExceptionConverter')->willReturn($converter);
        $other = Exception::new(new \PDOException('syntax error'));
        $inner = new DriverException($other, null);
        $converter->expects(self::once())->method('convert')->with($other, null)
            ->willReturn($inner);

        $wrapped = (new LostConnectionFactory())->wrap($driver)->getExceptionConverter();

        self::assertSame($inner, $wrapped->convert($other, null));
        self::assertInstanceOf(ConnectionLost::class, $wrapped->convert(
            Exception::new(new \PDOException('no connection to the server')),
            null
        ));
    }
}
