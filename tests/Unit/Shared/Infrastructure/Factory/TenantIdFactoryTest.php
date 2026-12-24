<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Factory;

use App\Shared\Infrastructure\Factory\TenantIdFactory;
use App\Tests\Support\TestTenant;
use App\Tests\Unit\UnitTestCase;

final class TenantIdFactoryTest extends UnitTestCase
{
    public function testCreatesATenantId(): void
    {
        $this->assertEquals(
            (new TestTenant())->id(),
            (new TenantIdFactory())->create(TestTenant::ID)
        );
    }
}
