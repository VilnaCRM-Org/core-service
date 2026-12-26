<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Application\Factory;

use App\Core\Customer\Application\DTO\TypeCreate;
use App\Core\Customer\Application\Factory\ConflictViolationExceptionFactory;
use App\Tests\Unit\UnitTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ConflictViolationExceptionFactoryTest extends UnitTestCase
{
    public function testCreatesOneTranslatedViolation(): void
    {
        $data = new TypeCreate('VIP');
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->expects($this->once())
            ->method('trans')
            ->with('value.not.unique', [], 'validators')
            ->willReturn('This value is already in use');

        $exception = (new ConflictViolationExceptionFactory($translator))
            ->create($data, 'value', 'VIP', 'value.not.unique');

        $violations = $exception->getConstraintViolationList();
        $this->assertCount(1, $violations);
        $this->assertSame('This value is already in use', $violations->get(0)->getMessage());
        $this->assertSame('value', $violations->get(0)->getPropertyPath());
        $this->assertSame('VIP', $violations->get(0)->getInvalidValue());
        $this->assertSame($data, $violations->get(0)->getRoot());
    }
}
