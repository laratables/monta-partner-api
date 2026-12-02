<?php

namespace Monta\PartnerApi\Http\Resources;

use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Contracts\Resources\CrudResource;

/**
 * Resource class for the Team Members API domain.
 *
 * Members can be invited by email or phone directly — there's no need to
 * create the user first. Public drivers don't need adding to a team at all.
 */
class TeamMembersResource implements CrudResource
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
        return $this->client->get('/team-members', $filters)->json() ?? [];
    }

    /**
     * Retrieve a single team member by ID.
     *
     * @return array<string, mixed>
     */
    public function find(int|string $id): array
    {
        return $this->client->get("/team-members/{$id}")->json() ?? [];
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
        return $this->client->post('/team-members', $data)->json() ?? [];
    }

    /**
     * Update a team member.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(int|string $id, array $data): array
    {
        return $this->client->patch("/team-members/{$id}", $data)->json() ?? [];
    }

    /**
     * Delete a team member.
     *
     * @return array<string, mixed>
     */
    public function delete(int|string $id): array
    {
        return $this->client->delete("/team-members/{$id}")->json() ?? [];
    }

    /**
     * Approve a team member who requested to join the team.
     *
     * @return array<string, mixed>
     */
    public function accept(int|string $id): array
    {
        return $this->client->post("/team-members/{$id}/accept")->json() ?? [];
    }

    /**
     * Resend an invite to a team member and reset its expiry date.
     *
     * @return array<string, mixed>
     */
    public function resendInvite(int|string $id): array
    {
        return $this->client->post("/team-members/{$id}/resend-invite")->json() ?? [];
    }

    /**
     * Invite up to 50 members to the same team in one request.
     *
     * Body: teamId, plus members (1-50 items), each taking the same fields as create().
     * Each member is processed independently and the response lists every input's
     * outcome in order. A failed member does not throw, so check each entry.
     *
     * @param  array<string, mixed> $data  e.g. ['teamId' => 123, 'members' => [['role' => 'user', 'email' => 'a@example.com']]]
     * @return array<int|string, mixed>
     */
    public function bulkInvite(array $data): array
    {
        return $this->client->post('/team-members/bulk', $data)->json() ?? [];
    }

    /**
     * Transfer team ownership to this member. The team owner and all team charge
     * points are reassigned to them, and they are promoted to admin.
     *
     * @return array<string, mixed>
     */
    public function transferOwnership(int|string $id): array
    {
        return $this->client->patch("/team-members/{$id}/transfer-ownership")->json() ?? [];
    }

    /**
     * Reject a team member who requested to join the team or was invited.
     *
     * @return array<string, mixed>
     */
    public function reject(int|string $id): array
    {
        return $this->client->post("/team-members/{$id}/reject")->json() ?? [];
    }

    /**
     * List a team's accepted members with each spend cap governing them (applied to
     * the member or their member group) and what they have used and have left this
     * period. Limits on the whole team, a charge key or a vehicle are not included.
     *
     * @return array<int|string, mixed>
     */
    public function spending(int|string $teamId): array
    {
        return $this->client->get("/teams/{$teamId}/member-spending")->json() ?? [];
    }
}
