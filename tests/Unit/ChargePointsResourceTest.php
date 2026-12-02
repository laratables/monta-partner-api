<?php

namespace Monta\PartnerApi\Tests\Unit;

use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Http\Client\Response;
use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Http\Resources\ChargePointsResource;
use Monta\PartnerApi\Tests\TestCase;
use Mockery\MockInterface;

class ChargePointsResourceTest extends TestCase
{
    private MontaClientInterface&MockInterface $client;
    private ChargePointsResource $resource;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client   = $this->mock(MontaClientInterface::class);
        $this->resource = new ChargePointsResource($this->client);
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
        $payload = ['data' => [['id' => 1]], 'total' => 1];

        $this->client
            ->shouldReceive('get')
            ->once()
            ->with('/charge-points', [])
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->list();

        $this->assertSame($payload, $result);
    }

    public function test_list_passes_filters_to_get(): void
    {
        $filters = ['perPage' => 50, 'page' => 2];

        $this->client
            ->shouldReceive('get')
            ->once()
            ->with('/charge-points', $filters)
            ->andReturn($this->buildResponse(['data' => []]));

        $this->resource->list($filters);
    }

    public function test_find_calls_get_with_id_in_path(): void
    {
        $payload = ['id' => 42, 'name' => 'Test CP'];

        $this->client
            ->shouldReceive('get')
            ->once()
            ->with('/charge-points/42')
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->find(42);

        $this->assertSame($payload, $result);
    }

    public function test_find_accepts_string_id(): void
    {
        $this->client
            ->shouldReceive('get')
            ->once()
            ->with('/charge-points/abc-123')
            ->andReturn($this->buildResponse(['id' => 'abc-123']));

        $this->resource->find('abc-123');
    }

    public function test_update_calls_patch_with_id_and_data(): void
    {
        $data    = ['name' => 'Renamed CP'];
        $payload = ['id' => 7, 'name' => 'Renamed CP'];

        $this->client
            ->shouldReceive('patch')
            ->once()
            ->with('/charge-points/7', $data)
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->update(7, $data);

        $this->assertSame($payload, $result);
    }

    public function test_delete_calls_delete_with_id_in_path(): void
    {
        $payload = ['id' => 1];

        $this->client
            ->shouldReceive('delete')
            ->once()
            ->with('/charge-points/7')
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->delete(7);

        $this->assertSame($payload, $result);
    }

    public function test_map_calls_get_with_bounding_box_query(): void
    {
        $payload = ['chargePoints' => [], 'sites' => []];

        $this->client
            ->shouldReceive('get')
            ->once()
            ->with('/charge-points/map', ['topLatitude' => 55.7, 'rightLongitude' => 12.6, 'bottomLatitude' => 55.6, 'leftLongitude' => 12.5, 'centerLatitude' => 55.65, 'centerLongitude' => 12.55, 'zoom' => 14, 'includeBusy' => true, 'includeAllOperators' => false])
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->map(['topLatitude' => 55.7, 'rightLongitude' => 12.6, 'bottomLatitude' => 55.6, 'leftLongitude' => 12.5, 'centerLatitude' => 55.65, 'centerLongitude' => 12.55, 'zoom' => 14, 'includeBusy' => true, 'includeAllOperators' => false]);

        $this->assertSame($payload, $result);
    }
}
