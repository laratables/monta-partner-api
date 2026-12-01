<?php

namespace Monta\PartnerApi\Http\Resources;

use Monta\PartnerApi\Contracts\MontaClientInterface;

/**
 * Resource class for the Team Member Profiles API domain.
 */
class TeamMemberProfilesResource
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
        return $this->client->get('/team-member-profiles', $filters)->json();
    }

    /**
     * Retrieve a single team member profile by ID.
     *
     * @return array<string, mixed>
     */
    public function find(int|string $id): array
    {
        return $this->client->get("/team-member-profiles/{$id}")->json();
    }

    /**
 * Create a team member profile.
     *
     * The teamId goes in the request body, e.g. ['teamId' => 123, 'name' => 'Staff'].
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        return $this->client->post('/team-member-profiles', $data)->json();
    }

    /**
     * Delete a team member profile.
     *
     * @return array<string, mixed>|null
     */
    public function delete(int|string $id): ?array
    {
        return $this->client->delete("/team-member-profiles/{$id}")->json();
    }

    /**
     * Update the members assigned to a team member profile.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function updateMembers(int|string $id, array $data): array
    {
        return $this->client->post("/team-member-profiles/{$id}/members", $data)->json();
    }
}
