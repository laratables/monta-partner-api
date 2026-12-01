<?php

namespace Monta\PartnerApi\Http\Resources;

use Monta\PartnerApi\Contracts\MontaClientInterface;

/**
 * Resource class for the Charge Points API domain.
 *
 * Each method calls the underlying MontaClient and returns the decoded JSON.
 * To start or stop a charge, use ChargesResource.
 *
 * Usage via DI:
 *   public function __construct(private ChargePointsResource $chargePoints) {}
 *   $this->chargePoints->list(['pageSize' => 50]);
 */
class ChargePointsResource
{
    public function __construct(private readonly MontaClientInterface $client) {}

    /**
     * List charge points with optional filters / pagination.
     *
     * @param  array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array
    {
        return $this->client->get('/charge-points', $filters)->json();
    }

    /**
     * Retrieve a single charge point by ID.
     *
     * @return array<string, mixed>
     */
    public function find(int|string $id): array
    {
        return $this->client->get("/charge-points/{$id}")->json();
    }

    /**
     * Update a charge point.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(int|string $id, array $data): array
    {
        return $this->client->patch("/charge-points/{$id}", $data)->json();
    }
}
