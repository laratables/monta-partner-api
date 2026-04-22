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
        $filters = ['pageSize' => 50, 'page' => 2];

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

    public function test_start_charge_posts_to_correct_endpoint(): void
    {
        $payload = ['chargeId' => 99];

        $this->client
            ->shouldReceive('post')
            ->once()
            ->with('/charge-points/5/start', [])
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->startCharge(5);

        $this->assertSame($payload, $result);
    }

    public function test_start_charge_passes_additional_payload(): void
    {
        $extra = ['userId' => 10];

        $this->client
            ->shouldReceive('post')
            ->once()
            ->with('/charge-points/5/start', $extra)
            ->andReturn($this->buildResponse(['chargeId' => 100]));

        $this->resource->startCharge(5, $extra);
    }

    public function test_stop_charge_posts_to_correct_endpoint(): void
    {
        $this->client
            ->shouldReceive('post')
            ->once()
            ->with('/charge-points/5/stop')
            ->andReturn($this->buildResponse(['stopped' => true]));

        $result = $this->resource->stopCharge(5);

        $this->assertSame(['stopped' => true], $result);
    }
}
