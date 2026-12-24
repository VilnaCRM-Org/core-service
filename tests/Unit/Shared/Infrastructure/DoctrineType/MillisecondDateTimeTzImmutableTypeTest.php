<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\DoctrineType;

use App\Shared\Infrastructure\DoctrineType\MillisecondDateTimeTzImmutableType;
use App\Tests\Unit\UnitTestCase;
use DateTimeImmutable;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidFormat;
use Doctrine\DBAL\Types\Exception\InvalidType;

final class MillisecondDateTimeTzImmutableTypeTest extends UnitTestCase
{
    private MillisecondDateTimeTzImmutableType $type;
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        parent::setUp();

        $this->type = new MillisecondDateTimeTzImmutableType();
        $this->platform = new PostgreSQLPlatform();
    }

    public function testKeepsMillisecondsInTheColumn(): void
    {
        $this->assertSame(
            'TIMESTAMP(3) WITH TIME ZONE',
            $this->type->getSQLDeclaration([], $this->platform)
        );
    }

    public function testWritesMillisecondsInUtc(): void
    {
        $value = new DateTimeImmutable('2026-12-23T10:11:12.345678+16:00');

        $this->assertSame(
            '2026-12-22 18:11:12.345+00:00',
            $this->type->convertToDatabaseValue($value, $this->platform)
        );
        $this->assertSame('+16:00', $value->format('P'));
    }

    public function testReadsEveryOffsetAsUtc(): void
    {
        $value = $this->type->convertToPHPValue('2026-12-23 10:11:12.34+02', $this->platform);

        $this->assertInstanceOf(DateTimeImmutable::class, $value);
        $this->assertSame(
            '2026-12-23T08:11:12.340 UTC',
            $value->format('Y-m-d\TH:i:s.v e')
        );
    }

    public function testKeepsNull(): void
    {
        $this->assertNull($this->type->convertToDatabaseValue(null, $this->platform));
        $this->assertNull($this->type->convertToPHPValue(null, $this->platform));
    }

    public function testRejectsAnotherType(): void
    {
        $this->expectException(InvalidType::class);

        $this->type->convertToDatabaseValue('2026-12-23', $this->platform);
    }

    public function testRejectsTextThatIsNotADate(): void
    {
        $this->expectException(InvalidFormat::class);

        $this->type->convertToPHPValue('not a date', $this->platform);
    }
}
