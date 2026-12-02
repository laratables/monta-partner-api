<?php

namespace Monta\PartnerApi\Tests\Unit;

use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Http\Client\Response;
use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Http\Resources\TeamMemberProfilesResource;
use Monta\PartnerApi\Tests\TestCase;
use Mockery\MockInterface;

class TeamMemberProfilesResourceTest extends TestCase
{
    private MontaClientInterface&MockInterface $client;
    private TeamMemberProfilesResource $resource;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client   = $this->mock(MontaClientInterface::class);
        $this->resource = new TeamMemberProfilesResource($this->client);
    }

    /** Build a real Response object without going through Http::fake(). */
    private function buildResponse(array $body, int $status = 200): Response
    {
        return new Response(
            new GuzzleResponse(
                $status,
                ['Content-Type' => 'application/json'],
                json_encode($body),
            )
        );
    }

    public function test_list_calls_get_with_correct_endpoint(): void
    {
        $payload = ['data' => []];

        $this->client
            ->shouldReceive('get')
            ->once()
            ->with('/team-member-profiles', ['perPage' => 10])
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->list(['perPage' => 10]);

        $this->assertSame($payload, $result);
    }

    public function test_find_calls_get_with_id_in_path(): void
    {
        $payload = ['id' => 1];

        $this->client
            ->shouldReceive('get')
            ->once()
            ->with('/team-member-profiles/5')
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->find(5);

        $this->assertSame($payload, $result);
    }

    public function test_create_posts_data(): void
    {
        $payload = ['id' => 1];

        $this->client
            ->shouldReceive('post')
            ->once()
            ->with('/team-member-profiles', ['teamId' => 123, 'name' => 'Staff', 'description' => 'Staff charging', 'role' => 'user', 'teamWalletChargePaymentType' => 'team', 'canPayForChargesCountryIds' => [1]])
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->create(['teamId' => 123, 'name' => 'Staff', 'description' => 'Staff charging', 'role' => 'user', 'teamWalletChargePaymentType' => 'team', 'canPayForChargesCountryIds' => [1]]);

        $this->assertSame($payload, $result);
    }

    public function test_update_calls_patch_with_id_and_data(): void
    {
        $data    = ['name' => 'Staff', 'priceGroupId' => 7];
        $payload = ['id' => 5];

        $this->client
            ->shouldReceive('patch')
            ->once()
            ->with('/team-member-profiles/5', $data)
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->update(5, $data);

        $this->assertSame($payload, $result);
    }

    public function test_delete_calls_delete_with_id_in_path(): void
    {
        $payload = ['id' => 1];

        $this->client
            ->shouldReceive('delete')
            ->once()
            ->with('/team-member-profiles/5')
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->delete(5);

        $this->assertSame($payload, $result);
    }

    public function test_update_members_posts_to_members_endpoint(): void
    {
        $data    = ['action' => 'add', 'team_member_ids' => [1, 2]];
        $payload = ['id' => 5];

        $this->client
            ->shouldReceive('post')
            ->once()
            ->with('/team-member-profiles/5/members', $data)
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->updateMembers(5, $data);

        $this->assertSame($payload, $result);
    }
}
