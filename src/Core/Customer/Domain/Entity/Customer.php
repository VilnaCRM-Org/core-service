<?php

declare(strict_types=1);

namespace App\Core\Customer\Domain\Entity;

use App\Core\Customer\Domain\ValueObject\CustomerUpdate;
use App\Shared\Domain\ValueObject\TenantId;
use App\Shared\Domain\ValueObject\UlidInterface;
use DateTime;
use DateTimeImmutable;

class Customer implements CustomerInterface
{
    private string $initials;
    private string $email;
    private string $phone;
    private string $leadSource;
    private CustomerType $type;
    private CustomerStatus $status;
    private bool $confirmed;
    private UlidInterface $ulid;
    private TenantId $tenantId;
    private DateTimeImmutable $createdAt;
    private DateTime $updatedAt;

    public function __construct(
        string $initials,
        string $email,
        string $phone,
        string $leadSource,
        CustomerType $type,
        CustomerStatus $status,
        ?bool $confirmed,
        UlidInterface $ulid,
        TenantId $tenantId,
        ?DateTimeImmutable $createdAt = null,
    ) {
        $this->initials = $initials;
        $this->email = $this->normalizeEmail($email);
        $this->phone = $phone;
        $this->leadSource = $leadSource;
        $this->type = $type;
        $this->status = $status;
        $this->confirmed = $confirmed ?? false;
        $this->ulid = $ulid;
        $this->tenantId = $tenantId;
        $this->createdAt = $createdAt ?? new DateTimeImmutable();
        $this->updatedAt = new DateTime();
    }

    public function getUlid(): string
    {
        return (string) $this->ulid;
    }

    /**
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function setUlid(UlidInterface $ulid): void
    {
        $this->ulid = $ulid;
    }

    /**
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function getTenantId(): TenantId
    {
        return $this->tenantId;
    }

    public function getInitials(): string
    {
        return $this->initials;
    }

    public function setInitials(string $initials): void
    {
        $this->initials = $initials;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): void
    {
        $this->email = $this->normalizeEmail($email);
    }

    public function getPhone(): string
    {
        return $this->phone;
    }

    /**
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function setPhone(string $phone): void
    {
        $this->phone = $phone;
    }

    public function getLeadSource(): string
    {
        return $this->leadSource;
    }

    /**
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function setLeadSource(string $leadSource): void
    {
        $this->leadSource = $leadSource;
    }

    public function getType(): CustomerType
    {
        return $this->type;
    }

    /**
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function setType(CustomerType $type): void
    {
        $this->type = $type;
    }

    public function getStatus(): CustomerStatus
    {
        return $this->status;
    }

    /**
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function setStatus(CustomerStatus $status): void
    {
        $this->status = $status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function setCreatedAt(DateTimeImmutable $createdAt): void
    {
        $this->createdAt = $createdAt;
    }

    public function getUpdatedAt(): DateTime
    {
        return $this->updatedAt;
    }

    /**
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function setUpdatedAt(DateTime $updatedAt): void
    {
        $this->updatedAt = $updatedAt;
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed;
    }

    /**
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function setConfirmed(bool $confirmed): void
    {
        $this->confirmed = $confirmed;
    }

    public function update(CustomerUpdate $updateData): void
    {
        $this->initials = $updateData->newInitials;
        $this->email = $this->normalizeEmail($updateData->newEmail);
        $this->phone = $updateData->newPhone;
        $this->leadSource = $updateData->newLeadSource;
        $this->type = $updateData->newType;
        $this->status = $updateData->newStatus;
        $this->confirmed = $updateData->newConfirmed;
        $this->updatedAt = new DateTime();
    }

    private function normalizeEmail(string $email): string
    {
        return strtolower($email);
    }
}
