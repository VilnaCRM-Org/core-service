<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Application\Processor;

use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Core\Customer\Application\DTO\CustomerCreate;
use App\Core\Customer\Application\Factory\ConflictViolationExceptionFactory;
use App\Core\Customer\Application\Processor\CustomerEmailConflictProcessor;
use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Exception\CustomerEmailAlreadyUsedException;
use App\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Contracts\Translation\TranslatorInterface;

final class CustomerEmailConflictProcessorTest extends UnitTestCase
{
    private ProcessorInterface&MockObject $inner;
    private TranslatorInterface&MockObject $translator;
    private CustomerEmailConflictProcessor $processor;
    private CustomerCreate $data;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inner = $this->createMock(ProcessorInterface::class);
        $this->translator = $this->createMock(TranslatorInterface::class);
        $this->processor = new CustomerEmailConflictProcessor(
            $this->inner,
            new ConflictViolationExceptionFactory($this->translator)
        );
        $this->data = new CustomerCreate(
            'JD',
            'john@example.com',
            '+380501234567',
            'Google',
            '/api/customer_types/x',
            '/api/customer_statuses/x',
            true
        );
    }

    public function testReturnsTheCustomerOfTheInnerProcessor(): void
    {
        $customer = $this->createMock(Customer::class);
        $operation = new Post();
        $this->inner->expects($this->once())
            ->method('process')
            ->with($this->data, $operation, ['ulid' => 'x'], ['a' => 'b'])
            ->willReturn($customer);

        $this->assertSame($customer, $this->processor->process(
            $this->data,
            $operation,
            ['ulid' => 'x'],
            ['a' => 'b']
        ));
    }

    public function testReportsALostRaceLikeTheValidator(): void
    {
        $this->inner->method('process')
            ->willThrowException(new CustomerEmailAlreadyUsedException());
        $this->translator->method('trans')
            ->with('email.not.unique', [], 'validators')
            ->willReturn('This email address is already registered');

        try {
            $this->processor->process($this->data, new Post());
            $this->fail('The conflict must be reported.');
        } catch (ValidationException $exception) {
            $this->assertCount(1, $exception->getConstraintViolationList());
            $violation = $exception->getConstraintViolationList()->get(0);
            $this->assertSame('email', $violation->getPropertyPath());
            $this->assertSame('john@example.com', $violation->getInvalidValue());
            $this->assertSame($this->data, $violation->getRoot());
            $this->assertSame(
                'This email address is already registered',
                $violation->getMessage()
            );
        }
    }
}
