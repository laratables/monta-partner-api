<?php

namespace Monta\PartnerApi\Http\Resources;

use Monta\PartnerApi\Contracts\MontaClientInterface;

/**
 * Resource class for the Charge Points API domain.
 *
 * This is a template — copy it for Charges, Teams, Wallets, Webhooks, etc.
 * Each method calls the underlying MontaClient and returns the decoded JSON.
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

    /**
     * Start a charge on the given charge point.
     *
     * @param  array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function startCharge(int|string $chargePointId, array $payload = []): array
    {
        return $this->client->post("/charge-points/{$chargePointId}/start", $payload)->json();
    }

    /**
     * Stop the active charge on the given charge point.
     *
     * @return array<string, mixed>
     */
    public function stopCharge(int|string $chargePointId): array
    {
        return $this->client->post("/charge-points/{$chargePointId}/stop")->json();
    }
}
