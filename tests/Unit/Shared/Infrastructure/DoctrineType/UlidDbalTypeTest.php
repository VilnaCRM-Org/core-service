<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\DoctrineType;

use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\DoctrineType\UlidDbalType;
use App\Tests\Unit\UnitTestCase;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use ReflectionProperty;

final class UlidDbalTypeTest extends UnitTestCase
{
    private const string ULID = '01JKX8XGHVDZ46MWYMZT94YER4';
    private const string UUID = '0194fa8e-c23b-6fc8-6a73-d4fe924f3b04';

    private UlidDbalType $type;
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        parent::setUp();

        $this->type = new UlidDbalType();
        $this->platform = new PostgreSQLPlatform();
    }

    public function testIsStoredInANativeUuidColumn(): void
    {
        $this->assertSame('UUID', $this->type->getSQLDeclaration([], $this->platform));
    }

    public function testConvertsAUlidToUuidTextAndBack(): void
    {
        $this->assertSame(
            self::UUID,
            $this->type->convertToDatabaseValue(new Ulid(self::ULID), $this->platform)
        );
        $this->assertSame(
            self::ULID,
            (string) $this->type->convertToPHPValue(self::UUID, $this->platform)
        );
    }

    public function testKeepsNull(): void
    {
        $this->assertNull($this->type->convertToDatabaseValue(null, $this->platform));
        $this->assertNull($this->type->convertToPHPValue(null, $this->platform));
    }

    public function testUuidTextSortsLikeTheUlid(): void
    {
        $ulids = array_map(fn (): string => (string) $this->faker->ulid(), range(1, 20));
        $uuids = array_map(
            fn (string $ulid): ?string => $this->type->convertToDatabaseValue(
                new Ulid($ulid),
                $this->platform
            ),
            $ulids
        );
        sort($ulids);
        sort($uuids);

        $this->assertSame($ulids, array_map(
            fn (string $uuid): string => (string) $this->type->convertToPHPValue(
                $uuid,
                $this->platform
            ),
            $uuids
        ));
    }

    public function testKeepsOneTransformer(): void
    {
        $property = new ReflectionProperty(UlidDbalType::class, 'transformer');

        $this->type->convertToPHPValue(self::UUID, $this->platform);
        $transformer = $property->getValue($this->type);
        $this->type->convertToPHPValue(self::UUID, $this->platform);

        $this->assertNotNull($transformer);
        $this->assertSame($transformer, $property->getValue($this->type));
    }
}
