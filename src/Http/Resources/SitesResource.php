<?php

namespace Monta\PartnerApi\Http\Resources;

use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Contracts\Resources\CrudResource;

/**
 * Resource class for the (charge) Sites API domain.
 */
class SitesResource implements CrudResource
{
    public function __construct(private readonly MontaClientInterface $client) {}

    /**
     * List sites with optional filters / pagination. Requires the charge-points:read scope.
     *
     * Filters include page (zero-based), perPage (1-100), teamId, name and city (partial,
     * case-insensitive), countryId, partnerExternalId, operatorId, includeDeleted and
     * sortByLocation ('lat,long', nearest first).
     *
     * @param  array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array
    {
        return $this->client->get('/sites', $filters)->json() ?? [];
    }

    /**
     * Retrieve a single site by ID. Requires the charge-points:read scope.
     *
     * @return array<string, mixed>
     */
    public function find(int|string $id): array
    {
        return $this->client->get("/sites/{$id}")->json() ?? [];
    }

    /**
     * Create a site. Requires the charge-points:write scope.
     *
     * Required: teamId, name, visibility ('private' or 'public': who can charge, not map
     * visibility) and address. countryId is always required in the address; address1,
     * city and zipCode must all be given (coordinates are geocoded) or all left null,
     * in which case latitude and longitude are required. Optional fields include
     * showOnMap (default true), driverSupportVisibility ('inherit', 'public' or 'off'),
     * partnerExternalId, metadata and note. operatorId is deprecated.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        return $this->client->post('/sites', $data)->json() ?? [];
    }

    /**
     * Update (patch) a site. Requires the charge-points:write scope.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(int|string $id, array $data): array
    {
        return $this->client->patch("/sites/{$id}", $data)->json() ?? [];
    }

    /**
     * Delete a site. Requires the charge-points:delete scope. This also removes the
     * charge points from the site.
     *
     * @return array<string, mixed>
     */
    public function delete(int|string $id): array
    {
        return $this->client->delete("/sites/{$id}")->json() ?? [];
    }
}
