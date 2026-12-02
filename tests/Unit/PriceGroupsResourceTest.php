<?php

namespace Monta\PartnerApi\Tests\Unit;

use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Http\Client\Response;
use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Http\Resources\PriceGroupsResource;
use Monta\PartnerApi\Tests\TestCase;
use Mockery\MockInterface;

class PriceGroupsResourceTest extends TestCase
{
    private MontaClientInterface&MockInterface $client;
    private PriceGroupsResource $resource;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client   = $this->mock(MontaClientInterface::class);
        $this->resource = new PriceGroupsResource($this->client);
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
            ->with('/price-groups', ['perPage' => 10])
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
            ->with('/price-groups/5')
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
            ->with('/price-groups', ['name' => 'Members', 'type' => 'member', 'masterPrice' => ['price' => 25]])
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->create(['name' => 'Members', 'type' => 'member', 'masterPrice' => ['price' => 25]]);

        $this->assertSame($payload, $result);
    }

    public function test_update_calls_put_with_id_and_data(): void
    {
        $payload = ['id' => 1];

        $this->client
            ->shouldReceive('put')
            ->once()
            ->with('/price-groups/5', ['name' => 'Renamed'])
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
            ->with('/price-groups/5')
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->delete(5);

        $this->assertSame($payload, $result);
    }

    public function test_apply_posts_selected_charge_point_and_site_ids(): void
    {
        $payload = ['id' => 1];

        $this->client
            ->shouldReceive('put')
            ->once()
            ->with('/price-groups/5/apply', ['selectedChargePointIds' => [1, 2], 'selectedSiteIds' => [3], 'teamId' => 123])
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->apply(5, ['selectedChargePointIds' => [1, 2], 'selectedSiteIds' => [3], 'teamId' => 123]);

        $this->assertSame($payload, $result);
    }

    public function test_set_default_calls_put_on_default_endpoint(): void
    {
        $payload = ['id' => 5, 'default' => true];

        $this->client
            ->shouldReceive('put')
            ->once()
            ->with('/price-groups/5/default')
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->setDefault(5);

        $this->assertSame($payload, $result);
    }
}
