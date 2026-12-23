<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\ValueObject;

use App\Shared\Domain\Exception\InvalidTenantIdException;
use App\Shared\Domain\ValueObject\TenantId;
use App\Tests\Unit\UnitTestCase;

final class TenantIdTest extends UnitTestCase
{
    private const string TENANT_ID = '01JKX8XGHV0000000000000000';

    public function testKeepsACanonicalUlid(): void
    {
        $this->assertSame(self::TENANT_ID, (string) new TenantId(self::TENANT_ID));
    }

    /**
     * @dataProvider invalidTenantIds
     */
    public function testRejectsAnythingElse(string $value): void
    {
        $this->expectException(InvalidTenantIdException::class);
        $this->expectExceptionMessage('The tenant id must be a canonical ULID.');

        new TenantId($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public function invalidTenantIds(): iterable
    {
        yield 'empty' => [''];
        yield 'lower case' => [strtolower(self::TENANT_ID)];
        yield 'too long' => [self::TENANT_ID . '0'];
        yield 'trailing new line' => [self::TENANT_ID . "\n"];
        yield 'leading space' => [' ' . self::TENANT_ID];
        yield 'too big' => ['8ZZZZZZZZZZZZZZZZZZZZZZZZZ'];
        yield 'forbidden letter' => ['01JKX8XGHVU000000000000000'];
        yield 'uuid' => ['0194fa8e-c23b-0000-0000-000000000000'];
    }
}
