<?php

namespace Monta\PartnerApi\Http\Resources;

use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Contracts\Resources\CrudResource;

/**
 * Resource class for the Teams API domain.
 */
class TeamsResource implements CrudResource
{
    public function __construct(private readonly MontaClientInterface $client) {}

    /**
     * List teams with optional filters / pagination. Requires the teams:read scope.
     *
     * Filters include page (zero-based), perPage (1-100), operatorId, featureGroupId,
     * fromUpdatedAt (ISO 8601), includeDeleted, ids (comma-separated) and type
     * (personal, private, professional, operator). partnerExternalId is deprecated:
     * use customFields=externalId:<value> instead.
     *
     * @param  array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array
    {
        return $this->client->get('/teams', $filters)->json() ?? [];
    }

    /**
     * Retrieve a single team by ID. Requires the teams:read scope.
     *
     * @return array<string, mixed>
     */
    public function find(int|string $id): array
    {
        return $this->client->get("/teams/{$id}")->json() ?? [];
    }

    /**
     * Create a team. Requires the teams:write scope.
     *
     * Required: name, contactEmail, type ('private', 'professional' or 'operator') and
     * address (only countryId is mandatory; address1, city and zipCode must be given
     * together or all left null). Optional fields include the owner (userId or
     * userEmail), operatorId (defaults to the consumer's operator), financeEmail,
     * companyName, vatNumber, category (e.g. 'parking') and joinCode (unique across
     * Monta, 422 if taken). partnerExternalId and partnerCustomPayload are deprecated:
     * use customFields instead.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        return $this->client->post('/teams', $data)->json() ?? [];
    }

    /**
     * Update (patch) a team. Requires the teams:write scope. Omitted fields are left
     * unchanged. Use PATCH /teams/{id}/operator-team to change the operator team status.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(int|string $id, array $data): array
    {
        return $this->client->patch("/teams/{$id}", $data)->json() ?? [];
    }

    /**
     * Delete a team. Requires the teams:delete scope.
     *
     * @return array<string, mixed>
     */
    public function delete(int|string $id): array
    {
        return $this->client->delete("/teams/{$id}")->json() ?? [];
    }
}
