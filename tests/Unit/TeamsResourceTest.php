<?php

namespace Monta\PartnerApi\Tests\Unit;

use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Http\Client\Response;
use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Http\Resources\TeamsResource;
use Monta\PartnerApi\Tests\TestCase;
use Mockery\MockInterface;

class TeamsResourceTest extends TestCase
{
    private MontaClientInterface&MockInterface $client;
    private TeamsResource $resource;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client   = $this->mock(MontaClientInterface::class);
        $this->resource = new TeamsResource($this->client);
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
            ->with('/teams', ['perPage' => 10, 'type' => 'professional'])
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->list(['perPage' => 10, 'type' => 'professional']);

        $this->assertSame($payload, $result);
    }

    public function test_find_calls_get_with_id_in_path(): void
    {
        $payload = ['id' => 1];

        $this->client
            ->shouldReceive('get')
            ->once()
            ->with('/teams/5')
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
            ->with('/teams', ['name' => 'Acme Car Park', 'contactEmail' => 'ops@acme.test', 'type' => 'professional', 'address' => ['countryId' => 1]])
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->create(['name' => 'Acme Car Park', 'contactEmail' => 'ops@acme.test', 'type' => 'professional', 'address' => ['countryId' => 1]]);

        $this->assertSame($payload, $result);
    }

    public function test_update_calls_patch_with_id_and_data(): void
    {
        $payload = ['id' => 1];

        $this->client
            ->shouldReceive('patch')
            ->once()
            ->with('/teams/5', ['name' => 'Renamed'])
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
            ->with('/teams/5')
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->delete(5);

        $this->assertSame($payload, $result);
    }
}
