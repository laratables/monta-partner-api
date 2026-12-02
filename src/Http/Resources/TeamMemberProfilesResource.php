<?php

namespace Monta\PartnerApi\Http\Resources;

use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Contracts\Resources\CrudResource;

/**
 * Resource class for the Team Member Profiles API domain.
 */
class TeamMemberProfilesResource implements CrudResource
{
    public function __construct(private readonly MontaClientInterface $client) {}

    /**
     * List team member profiles with optional filters / pagination.
     *
     * @param  array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array
    {
        return $this->client->get('/team-member-profiles', $filters)->json() ?? [];
    }

    /**
     * Retrieve a single team member profile by ID.
     *
     * @return array<string, mixed>
     */
    public function find(int|string $id): array
    {
        return $this->client->get("/team-member-profiles/{$id}")->json() ?? [];
    }

    /**
     * Create a team member profile.
     *
     * Required: name, description, role ('admin', 'user' or 'other'),
     * teamWalletChargePaymentType (e.g. 'none', 'team', 'all') and
     * canPayForChargesCountryIds. Optional: teamId, priceGroupId (defaults to the
     * team's default price group), costGroupId, kwhPriceCapAc/Dc, the can*
     * permission flags and the reimbursement settings.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        return $this->client->post('/team-member-profiles', $data)->json() ?? [];
    }

    /**
     * Update a team member profile's settings, which apply to every member in it.
     *
     * Fields include name, description, role ('admin', 'user' or 'other'),
     * teamWalletChargePaymentType (e.g. 'none', 'team', 'all'),
     * canPayForChargesCountryIds, priceGroupId (defaults to the team's default
     * price group), costGroupId, kwhPriceCapAc/Dc and the can* permission flags.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(int|string $id, array $data): array
    {
        return $this->client->patch("/team-member-profiles/{$id}", $data)->json() ?? [];
    }

    /**
     * Delete a team member profile.
     *
     * @return array<string, mixed>
     */
    public function delete(int|string $id): array
    {
        return $this->client->delete("/team-member-profiles/{$id}")->json() ?? [];
    }

    /**
     * Add or remove members of a team member profile.
     *
     * @param  array<string, mixed> $data  e.g. ['action' => 'add', 'team_member_ids' => [1, 2]] ('add' or 'remove')
     * @return array<string, mixed>
     */
    public function updateMembers(int|string $id, array $data): array
    {
        return $this->client->post("/team-member-profiles/{$id}/members", $data)->json() ?? [];
    }
}
