<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Application\Processor;

use ApiPlatform\Metadata\Delete;
use App\Core\Customer\Application\Processor\CustomerReferenceDeleteProcessor;
use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Domain\Repository\StatusRepositoryInterface;
use App\Core\Customer\Domain\Repository\TypeRepositoryInterface;
use App\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\MockObject;

final class CustomerReferenceDeleteProcessorTest extends UnitTestCase
{
    private StatusRepositoryInterface&MockObject $statuses;
    private TypeRepositoryInterface&MockObject $types;
    private CustomerReferenceDeleteProcessor $processor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->statuses = $this->createMock(StatusRepositoryInterface::class);
        $this->types = $this->createMock(TypeRepositoryInterface::class);
        $this->processor = new CustomerReferenceDeleteProcessor($this->statuses, $this->types);
    }

    public function testDeletesAType(): void
    {
        $type = $this->createMock(CustomerType::class);
        $this->types->expects($this->once())->method('delete')->with($type);
        $this->statuses->expects($this->never())->method('delete');

        $this->assertNull($this->processor->process($type, new Delete()));
    }

    public function testDeletesAStatus(): void
    {
        $status = $this->createMock(CustomerStatus::class);
        $this->statuses->expects($this->once())->method('delete')->with($status);
        $this->types->expects($this->never())->method('delete');

        $this->assertNull($this->processor->process($status, new Delete()));
    }
}
