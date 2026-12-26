<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Application\Processor;

use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Core\Customer\Application\DTO\TypeCreate;
use App\Core\Customer\Application\Factory\ConflictViolationExceptionFactory;
use App\Core\Customer\Application\Processor\CustomerReferenceValueConflictProcessor;
use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Domain\Exception\CustomerReferenceValueAlreadyUsedException;
use App\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Contracts\Translation\TranslatorInterface;

final class CustomerReferenceValueConflictProcessorTest extends UnitTestCase
{
    private ProcessorInterface&MockObject $inner;
    private TranslatorInterface&MockObject $translator;
    private CustomerReferenceValueConflictProcessor $processor;
    private TypeCreate $data;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inner = $this->createMock(ProcessorInterface::class);
        $this->translator = $this->createMock(TranslatorInterface::class);
        $this->processor = new CustomerReferenceValueConflictProcessor(
            $this->inner,
            new ConflictViolationExceptionFactory($this->translator)
        );
        $this->data = new TypeCreate('VIP');
    }

    /**
     * @dataProvider entities
     *
     * @param class-string<CustomerType|CustomerStatus> $class
     */
    public function testReturnsTheResultOfTheInnerProcessor(string $class): void
    {
        $entity = $this->createMock($class);
        $operation = new Post();
        $this->inner->expects($this->once())
            ->method('process')
            ->with($this->data, $operation, ['ulid' => 'x'], ['a' => 'b'])
            ->willReturn($entity);

        $this->assertSame($entity, $this->processor->process(
            $this->data,
            $operation,
            ['ulid' => 'x'],
            ['a' => 'b']
        ));
    }

    /**
     * @return iterable<string, array{class-string<CustomerType|CustomerStatus>}>
     */
    public function entities(): iterable
    {
        yield 'type' => [CustomerType::class];
        yield 'status' => [CustomerStatus::class];
    }

    public function testReportsATakenValueAsAViolation(): void
    {
        $this->inner->method('process')
            ->willThrowException(new CustomerReferenceValueAlreadyUsedException());
        $this->translator->method('trans')
            ->with('value.not.unique', [], 'validators')
            ->willReturn('This value is already in use');

        try {
            $this->processor->process($this->data, new Post());
            $this->fail('The conflict must be reported.');
        } catch (ValidationException $exception) {
            $this->assertCount(1, $exception->getConstraintViolationList());
            $violation = $exception->getConstraintViolationList()->get(0);
            $this->assertSame('value', $violation->getPropertyPath());
            $this->assertSame('VIP', $violation->getInvalidValue());
            $this->assertSame($this->data, $violation->getRoot());
            $this->assertSame('This value is already in use', $violation->getMessage());
        }
    }
}
