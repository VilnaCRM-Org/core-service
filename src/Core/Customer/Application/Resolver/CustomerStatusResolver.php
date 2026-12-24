<?php

declare(strict_types=1);

namespace App\Core\Customer\Application\Resolver;

use ApiPlatform\Metadata\Exception\ItemNotFoundException;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Operation;
use App\Core\Customer\Application\DTO\StatusPatch;
use App\Core\Customer\Domain\Entity\CustomerStatus;
use App\Core\Customer\Domain\Exception\CustomerStatusNotFoundException;
use App\Core\Customer\Domain\Repository\StatusRepositoryInterface;

final readonly class CustomerStatusResolver
{
    public function __construct(
        private IriConverterInterface $iriConverter,
        private StatusRepositoryInterface $repository,
    ) {
    }

    /**
     * @param array<string, CustomerStatus|array|string|int|float|bool|null> $context
     */
    public function resolve(
        StatusPatch $data,
        array $context,
        Operation $operation
    ): CustomerStatus {
        $existing = $context['previous_data'] ?? null;

        return match (true) {
            $existing instanceof CustomerStatus => $this->reload($existing),
            default => $this->resolveFromIri($data->id, $context, $operation),
        };
    }

    /**
     * API Platform keeps a clone as the previous data. A clone is not a managed
     * entity, so saving it would insert a second row.
     */
    private function reload(CustomerStatus $previous): CustomerStatus
    {
        $ulid = $previous->getUlid();

        return $this->repository->find($ulid)
            ?? throw new CustomerStatusNotFoundException($ulid);
    }

    /**
     * @param array<string, CustomerStatus|array|string|int|float|bool|null> $context
     */
    private function fetchResource(
        string $iri,
        array $context,
        Operation $operation
    ): object {
        try {
            return $this->iriConverter->getResourceFromIri($iri, $context, $operation);
        } catch (ItemNotFoundException) {
            throw new CustomerStatusNotFoundException($iri);
        }
    }

    private function requireIri(?string $iri): string
    {
        return $this->requireResolvedIri(trim($iri ?? ''));
    }

    private function requireResolvedIri(string $iri): string
    {
        return match ($iri) {
            '' => throw new CustomerStatusNotFoundException('unknown'),
            default => $iri,
        };
    }

    private function assertStatus(string $iri, object $resource): CustomerStatus
    {
        return match (true) {
            $resource instanceof CustomerStatus => $resource,
            default => throw new CustomerStatusNotFoundException($iri),
        };
    }

    /**
     * @param array<string, CustomerStatus|array|string|int|float|bool|null> $context
     */
    private function resolveFromIri(
        ?string $iri,
        array $context,
        Operation $operation
    ): CustomerStatus {
        $resolvedIri = $this->requireIri($iri);
        $resource = $this->fetchResource($resolvedIri, $context, $operation);

        return $this->assertStatus($resolvedIri, $resource);
    }
}
