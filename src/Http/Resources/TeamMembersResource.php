<?php

namespace Monta\PartnerApi\Http\Resources;

use Monta\PartnerApi\Contracts\MontaClientInterface;

/**
 * Resource class for the Team Members API domain.
 *
 * Members can be invited by email or phone directly — there's no need to
 * create the user first. Public drivers don't need adding to a team at all.
 */
class TeamMembersResource
{
    public function __construct(private readonly MontaClientInterface $client) {}

    /**
     * List team members with optional filters / pagination.
     *
     * @param  array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array
    {
        return $this->client->get('/team-members', $filters)->json();
    }

    /**
     * Retrieve a single team member by ID.
     *
     * @return array<string, mixed>
     */
    public function find(int|string $id): array
    {
        return $this->client->get("/team-members/{$id}")->json();
    }

    /**
     * Add (invite) a team member.
     *
     * Required: role ('admin', 'user' or 'other'), plus exactly one of userId,
     * email or phone (E.164, e.g. +447700900123). Never send more than one.
     * Optional fields include teamId, teamMemberProfileId, priceGroupId (defaults
     * to the team's default price group), chargePointIds and partnerExternalId.
     *
     * notifyUser defaults to false, so set it to true to send the invitation
     * email/SMS. immediateAccess grants access without waiting for acceptance.
     *
     * e.g. ['teamId' => 123, 'role' => 'user', 'email' => 'driver@example.com', 'teamMemberProfileId' => 45, 'notifyUser' => true].
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        return $this->client->post('/team-members', $data)->json();
    }

    /**
     * Update a team member.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(int|string $id, array $data): array
    {
        return $this->client->patch("/team-members/{$id}", $data)->json();
    }

    /**
     * Delete a team member.
     *
     * @return array<string, mixed>|null
     */
    public function delete(int|string $id): ?array
    {
        return $this->client->delete("/team-members/{$id}")->json();
    }
}
