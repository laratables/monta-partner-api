<?php

namespace Monta\PartnerApi\Tests\Unit;

use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Http\Client\Response;
use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Http\Resources\TeamMembersResource;
use Monta\PartnerApi\Tests\TestCase;
use Mockery\MockInterface;

class TeamMembersResourceTest extends TestCase
{
    private MontaClientInterface&MockInterface $client;
    private TeamMembersResource $resource;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client   = $this->mock(MontaClientInterface::class);
        $this->resource = new TeamMembersResource($this->client);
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
            ->with('/team-members', ['perPage' => 10])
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
            ->with('/team-members/5')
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
            ->with('/team-members', ['teamId' => 123, 'role' => 'user', 'email' => 'driver@example.com', 'notifyUser' => true])
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->create(['teamId' => 123, 'role' => 'user', 'email' => 'driver@example.com', 'notifyUser' => true]);

        $this->assertSame($payload, $result);
    }

    public function test_update_calls_patch_with_id_and_data(): void
    {
        $payload = ['id' => 1];

        $this->client
            ->shouldReceive('patch')
            ->once()
            ->with('/team-members/5', ['name' => 'Renamed'])
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->update(5, ['name' => 'Renamed']);

        $this->assertSame($payload, $result);
    }

    public function test_delete_calls_delete_with_id_in_path(): void
    {
        $payload = ['id' => 1];

        $this->client
            ->shouldReceive('delete')
            ->once()
            ->with('/team-members/5')
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->delete(5);

        $this->assertSame($payload, $result);
    }
}
