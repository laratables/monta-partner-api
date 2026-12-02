<?php

namespace Monta\PartnerApi\Http\Resources;

use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Contracts\Resources\Deletable;
use Monta\PartnerApi\Contracts\Resources\Findable;
use Monta\PartnerApi\Contracts\Resources\Listable;
use Monta\PartnerApi\Contracts\Resources\Updatable;

/**
 * Resource class for the Charge Points API domain.
 *
 * Each method calls the underlying MontaClient and returns the decoded JSON.
 * To start or stop a charge, use ChargesResource.
 *
 * Usage via DI:
 *   public function __construct(private ChargePointsResource $chargePoints) {}
 *   $this->chargePoints->list(['perPage' => 50]);
 */
class ChargePointsResource implements Listable, Findable, Updatable, Deletable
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
        return $this->client->get('/charge-points', $filters)->json() ?? [];
    }

    /**
     * Retrieve a single charge point by ID.
     *
     * @return array<string, mixed>
     */
    public function find(int|string $id): array
    {
        return $this->client->get("/charge-points/{$id}")->json() ?? [];
    }

    /**
     * Update a charge point.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(int|string $id, array $data): array
    {
        return $this->client->patch("/charge-points/{$id}", $data)->json() ?? [];
    }

    /**
     * Delete a charge point.
     *
     * @return array<string, mixed>
     */
    public function delete(int|string $id): array
    {
        return $this->client->delete("/charge-points/{$id}")->json() ?? [];
    }

    /**
     * Retrieve charge points / sites within a map bounding box. Requires the map:read scope.
     *
     * Required: topLatitude, bottomLatitude (-90 to 90), leftLongitude, rightLongitude
     * (-180 to 180), centerLatitude, centerLongitude, zoom (1-15), includeBusy (default
     * true) and includeAllOperators (default false = only our own charge points).
     *
     * The bounding box decides the area returned; zoom only decides the shape: below 14
     * you get clustered pins, from 14 upwards individual charge points and sites.
     *
     * @param  array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function map(array $query): array
    {
        return $this->client->get('/charge-points/map', $query)->json() ?? [];
    }
}
