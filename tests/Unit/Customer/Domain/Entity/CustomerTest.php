<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Domain\Entity;

use App\Core\Customer\Domain\Entity\Customer;
use App\Core\Customer\Domain\Entity\CustomerInterface;
use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Domain\ValueObject\CustomerUpdate;
use App\Shared\Infrastructure\Factory\UlidFactory;
use App\Shared\Infrastructure\Transformer\UlidTransformer;
use App\Shared\Infrastructure\Validator\UlidValidator;
use App\Tests\Support\TestTenant;
use App\Tests\Unit\UnitTestCase;
use DateTimeImmutable;

final class CustomerTest extends UnitTestCase
{
    private CustomerInterface $customer;
    private UlidTransformer $ulidTransformer;

    protected function setUp(): void
    {
        parent::setUp();

        $ulidFactory = new UlidFactory();
        $this->ulidTransformer = new UlidTransformer(
            $ulidFactory,
            new UlidValidator()
        );
        $ulid = $this->ulidTransformer
            ->transformFromSymfonyUlid($this->faker->ulid());

        $type = $this->createMock(CustomerType::class);
        $status = $this->createMock(CustomerStatus::class);

        $this->customer = new Customer(
            $this->faker->name(),
            $this->faker->email(),
            $this->faker->phoneNumber(),
            $this->faker->word(),
            $type,
            $status,
            false,
            $ulid,
            (new TestTenant())->id()
        );
    }

    public function testBelongsToOneTenant(): void
    {
        $this->assertEquals((new TestTenant())->id(), $this->customer->getTenantId());
    }

    public function testGetAndSetUlid(): void
    {
        $ulidString = $this->faker->ulid();
        $ulidObject = $this->ulidTransformer
            ->transformFromSymfonyUlid($ulidString);
        $this->customer->setUlid($ulidObject);
        $this->assertEquals($ulidString, $this->customer->getUlid());
    }

    public function testGetAndSetEmail(): void
    {
        $email = $this->faker->email();
        $this->customer->setEmail($email);
        $this->assertEquals($email, $this->customer->getEmail());
    }

    public function testConstructorNormalizesEmailToLowercase(): void
    {
        $ulid = $this->ulidTransformer
            ->transformFromSymfonyUlid($this->faker->ulid());
        $type = $this->createMock(CustomerType::class);
        $status = $this->createMock(CustomerStatus::class);

        $customer = new Customer(
            $this->faker->name(),
            'MiXeD@Example.COM',
            $this->faker->phoneNumber(),
            $this->faker->word(),
            $type,
            $status,
            false,
            $ulid,
            (new TestTenant())->id()
        );

        $this->assertSame('mixed@example.com', $customer->getEmail());
    }

    public function testSetEmailNormalizesToLowercase(): void
    {
        $this->customer->setEmail('MiXeD@Example.COM');

        $this->assertSame('mixed@example.com', $this->customer->getEmail());
    }

    public function testUpdateNormalizesEmailToLowercase(): void
    {
        $newType = $this->createMock(CustomerType::class);
        $newStatus = $this->createMock(CustomerStatus::class);

        $updateData = new CustomerUpdate(
            newInitials: 'New Name',
            newEmail: 'MiXeD@Example.COM',
            newPhone: '+1234567890',
            newLeadSource: 'newsletter',
            newType: $newType,
            newStatus: $newStatus,
            newConfirmed: true,
        );

        $this->customer->update($updateData);

        $this->assertSame('mixed@example.com', $this->customer->getEmail());
    }

    public function testGetAndSetInitials(): void
    {
        $initials = $this->faker->name();
        $this->customer->setInitials($initials);
        $this->assertEquals($initials, $this->customer->getInitials());
    }

    public function testGetAndSetPhone(): void
    {
        $phone = $this->faker->phoneNumber();
        $this->customer->setPhone($phone);
        $this->assertEquals($phone, $this->customer->getPhone());
    }

    public function testGetAndSetLeadSource(): void
    {
        $leadSource = $this->faker->word();
        $this->customer->setLeadSource($leadSource);
        $this->assertEquals($leadSource, $this->customer->getLeadSource());
    }

    public function testGetAndSetType(): void
    {
        $newType = $this->createMock(CustomerType::class);
        $this->customer->setType($newType);
        $this->assertEquals($newType, $this->customer->getType());
    }

    public function testGetAndSetStatus(): void
    {
        $newStatus = $this->createMock(CustomerStatus::class);
        $this->customer->setStatus($newStatus);
        $this->assertEquals($newStatus, $this->customer->getStatus());
    }

    public function testGetAndSetCreatedAt(): void
    {
        $createdAt = new DateTimeImmutable($this->faker->date('Y-m-d H:i:s'));
        $this->customer->setCreatedAt($createdAt);
        $this->assertEquals($createdAt, $this->customer->getCreatedAt());
    }

    public function testGetAndSetUpdatedAt(): void
    {
        $updatedAt = new \DateTime($this->faker->date('Y-m-d H:i:s'));
        $this->customer->setUpdatedAt($updatedAt);
        $this->assertEquals($updatedAt, $this->customer->getUpdatedAt());
    }

    public function testGetAndSetConfirmed(): void
    {
        $this->customer->setConfirmed(true);
        $this->assertTrue($this->customer->isConfirmed());

        $this->customer->setConfirmed(false);
        $this->assertFalse($this->customer->isConfirmed());
    }

    public function testUpdate(): void
    {
        $newType = $this->createMock(CustomerType::class);
        $newStatus = $this->createMock(CustomerStatus::class);

        $updateData = new CustomerUpdate(
            newInitials: 'New Name',
            newEmail: 'new@email.com',
            newPhone: '+1234567890',
            newLeadSource: 'newsletter',
            newType: $newType,
            newStatus: $newStatus,
            newConfirmed: true,
        );

        $this->customer->update($updateData);

        $this->assertEquals('New Name', $this->customer->getInitials());
        $this->assertEquals('new@email.com', $this->customer->getEmail());
        $this->assertEquals('+1234567890', $this->customer->getPhone());
        $this->assertEquals('newsletter', $this->customer->getLeadSource());
        $this->assertEquals($newType, $this->customer->getType());
        $this->assertEquals($newStatus, $this->customer->getStatus());
        $this->assertTrue($this->customer->isConfirmed());
    }

    public function testConstructorWithExplicitCreatedAt(): void
    {
        $ulid = $this->ulidTransformer
            ->transformFromSymfonyUlid($this->faker->ulid());
        $type = $this->createMock(CustomerType::class);
        $status = $this->createMock(CustomerStatus::class);
        $createdAt = new DateTimeImmutable('2023-01-01 12:00:00');

        $customer = new Customer(
            $this->faker->name(),
            $this->faker->email(),
            $this->faker->phoneNumber(),
            $this->faker->word(),
            $type,
            $status,
            false,
            $ulid,
            (new TestTenant())->id(),
            $createdAt
        );

        $this->assertEquals($createdAt, $customer->getCreatedAt());
    }

    /**
     * @dataProvider confirmations
     */
    public function testNoConfirmationMeansNotConfirmed(?bool $confirmed, bool $expected): void
    {
        $customer = new Customer(
            $this->faker->name(),
            $this->faker->email(),
            $this->faker->phoneNumber(),
            $this->faker->word(),
            $this->createMock(CustomerType::class),
            $this->createMock(CustomerStatus::class),
            $confirmed,
            $this->ulidTransformer->transformFromSymfonyUlid($this->faker->ulid()),
            (new TestTenant())->id()
        );

        $this->assertSame($expected, $customer->isConfirmed());
    }

    /**
     * @return iterable<string, array{?bool, bool}>
     */
    public function confirmations(): iterable
    {
        yield 'unknown' => [null, false];
        yield 'no' => [false, false];
        yield 'yes' => [true, true];
    }
}
