<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\ValueObject;

use App\Shared\Domain\ValueObject\Ulid;
use App\Tests\Unit\UnitTestCase;

final class UlidTest extends UnitTestCase
{
    public function testToStringReturnsOriginalUid(): void
    {
        $uid = (string) $this->faker->ulid();

        $this->assertSame($uid, (string) new Ulid($uid));
    }
}
