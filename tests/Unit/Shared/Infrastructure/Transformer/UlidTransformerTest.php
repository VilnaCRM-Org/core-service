<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Transformer;

use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\Factory\UlidFactory;
use App\Shared\Infrastructure\Transformer\UlidTransformer;
use App\Shared\Infrastructure\Validator\UlidValidator;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Uid\Ulid as SymfonyUlid;

final class UlidTransformerTest extends UnitTestCase
{
    private const string ULID = '01JKX8XGHVDZ46MWYMZT94YER4';
    private const string UUID = '0194fa8e-c23b-6fc8-6a73-d4fe924f3b04';

    private UlidTransformer $transformer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->transformer = new UlidTransformer(new UlidFactory(), new UlidValidator());
    }

    public function testGivesTheDatabaseUuidText(): void
    {
        $this->assertSame(self::UUID, $this->transformer->toDatabaseValue(new Ulid(self::ULID)));
        $this->assertSame(self::UUID, $this->transformer->toDatabaseValue(self::ULID));
        $this->assertSame(
            self::UUID,
            $this->transformer->toDatabaseValue(new SymfonyUlid(self::ULID))
        );
    }

    public function testGivesTheDatabaseNothingForAnInvalidUlid(): void
    {
        $this->assertNull($this->transformer->toDatabaseValue(null));
        $this->assertNull($this->transformer->toDatabaseValue('invalid-ulid-string'));
    }

    public function testReadsEveryRepresentation(): void
    {
        $expected = new Ulid(self::ULID);

        $this->assertEquals($expected, $this->transformer->toPhpValue(self::UUID));
        $this->assertEquals($expected, $this->transformer->toPhpValue(self::ULID));
        $this->assertEquals(
            $expected,
            $this->transformer->toPhpValue(new SymfonyUlid(self::ULID))
        );
        $this->assertSame($expected, $this->transformer->toPhpValue($expected));
        $this->assertNull($this->transformer->toPhpValue(null));
    }

    public function testTransformsASymfonyUlid(): void
    {
        $this->assertEquals(
            new Ulid(self::ULID),
            $this->transformer->transformFromSymfonyUlid(new SymfonyUlid(self::ULID))
        );
    }
}
