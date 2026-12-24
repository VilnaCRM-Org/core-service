<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\DoctrineType;

use App\Shared\Domain\ValueObject\TenantId;
use App\Shared\Infrastructure\DoctrineType\TenantIdDbalType;
use App\Tests\Unit\UnitTestCase;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

final class TenantIdDbalTypeTest extends UnitTestCase
{
    private const string TENANT_ID = '01JKX8XGHV0000000000000000';
    private const string UUID = '0194fa8e-c23b-0000-0000-000000000000';

    private TenantIdDbalType $type;
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        parent::setUp();

        $this->type = new TenantIdDbalType();
        $this->platform = new PostgreSQLPlatform();
    }

    public function testIsStoredInANativeUuidColumn(): void
    {
        $this->assertSame('UUID', $this->type->getSQLDeclaration([], $this->platform));
    }

    public function testConvertsATenantIdToUuidTextAndBack(): void
    {
        $tenantId = new TenantId(self::TENANT_ID);

        $this->assertSame(
            self::UUID,
            $this->type->convertToDatabaseValue($tenantId, $this->platform)
        );
        $this->assertEquals(
            $tenantId,
            $this->type->convertToPHPValue(self::UUID, $this->platform)
        );
        $this->assertSame(
            $tenantId,
            $this->type->convertToPHPValue($tenantId, $this->platform)
        );
    }

    public function testKeepsNull(): void
    {
        $this->assertNull($this->type->convertToDatabaseValue(null, $this->platform));
        $this->assertNull($this->type->convertToPHPValue(null, $this->platform));
    }
}
