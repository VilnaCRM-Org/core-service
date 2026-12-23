<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Validator;

use App\Shared\Application\Validator\StorableText;
use App\Shared\Application\Validator\StorableTextValidator;
use App\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Violation\ConstraintViolationBuilderInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class StorableTextValidatorTest extends UnitTestCase
{
    private ExecutionContextInterface&MockObject $context;
    private StorableTextValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->with('text.nul')->willReturn('no NUL');
        $this->context = $this->createMock(ExecutionContextInterface::class);
        $this->validator = new StorableTextValidator($translator);
        $this->validator->initialize($this->context);
    }

    /**
     * @dataProvider otherValues
     */
    public function testAcceptsEverythingElse(string|int|null $value): void
    {
        $this->context->expects($this->never())->method('buildViolation');

        $this->validator->validate($value, new StorableText());
    }

    /**
     * @return iterable<string, array{string|int|null}>
     */
    public function otherValues(): iterable
    {
        yield 'text' => ['Éva 0'];
        yield 'empty text' => [''];
        yield 'missing value' => [null];
        yield 'a value that is not text' => [0];
    }

    /**
     * @dataProvider valuesWithNul
     */
    public function testRejectsANulCharacter(string $value): void
    {
        $builder = $this->createMock(ConstraintViolationBuilderInterface::class);
        $builder->expects($this->once())->method('addViolation');
        $this->context->expects($this->once())
            ->method('buildViolation')
            ->with('no NUL')
            ->willReturn($builder);

        $this->validator->validate($value, new StorableText());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public function valuesWithNul(): iterable
    {
        yield 'first' => ["\0a"];
        yield 'middle' => ["a\0b"];
        yield 'last' => ["a\0"];
    }

    public function testRejectsAnotherConstraint(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate('text', new NotBlank());
    }
}
