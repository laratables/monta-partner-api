<?php

namespace Monta\PartnerApi\Http\Resources;

use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Contracts\Resources\CrudResource;

/**
 * Resource class for the Price Groups API domain.
 *
 * The kWh rate lives on the price group itself — set masterPrice and type
 * (public or member) when creating it. No separate tariff step is needed.
 * Then apply the group to charge points / sites with apply().
 */
class PriceGroupsResource implements CrudResource
{
    public function __construct(private readonly MontaClientInterface $client) {}

    /**
     * List price groups with optional filters / pagination.
     *
     * @param  array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array
    {
        return $this->client->get('/price-groups', $filters)->json() ?? [];
    }

    /**
     * Retrieve a single price group by ID.
     *
     * @return array<string, mixed>
     */
    public function find(int|string $id): array
    {
        return $this->client->get("/price-groups/{$id}")->json() ?? [];
    }

    /**
     * Create a price group.
     *
     * Required: name, type ('public' or 'member') and masterPrice (the kWh rate).
     * Optional: teamId and fees.
     * e.g. ['name' => 'Members', 'type' => 'member', 'masterPrice' => [...], 'teamId' => 123].
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        return $this->client->post('/price-groups', $data)->json() ?? [];
    }

    /**
     * Update a price group.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(int|string $id, array $data): array
    {
        return $this->client->put("/price-groups/{$id}", $data)->json() ?? [];
    }

    /**
     * Delete a price group.
     *
     * @return array<string, mixed>
     */
    public function delete(int|string $id): array
    {
        return $this->client->delete("/price-groups/{$id}")->json() ?? [];
    }

    /**
     * Apply a price group to charge points, sites or team members.
     *
     * Fields: selectedChargePointIds, selectedSiteIds and teamId (for team members).
     *
     * @param  array<string, mixed> $data  e.g. ['selectedChargePointIds' => [1, 2], 'selectedSiteIds' => [3], 'teamId' => 123]
     * @return array<string, mixed>
     */
    public function apply(int|string $id, array $data): array
    {
        return $this->client->put("/price-groups/{$id}/apply", $data)->json() ?? [];
    }

    /**
     * Set a price group as the default.
     *
     * @return array<string, mixed>
     */
    public function setDefault(int|string $id): array
    {
        return $this->client->put("/price-groups/{$id}/default")->json() ?? [];
    }
}
