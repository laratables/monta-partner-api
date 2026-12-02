<?php

namespace Monta\PartnerApi\Tests\Unit;

use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Http\Client\Response;
use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Http\Resources\ChargesResource;
use Monta\PartnerApi\Tests\TestCase;
use Mockery\MockInterface;

class ChargesResourceTest extends TestCase
{
    private MontaClientInterface&MockInterface $client;
    private ChargesResource $resource;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client   = $this->mock(MontaClientInterface::class);
        $this->resource = new ChargesResource($this->client);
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
            ->with('/charges', ['perPage' => 10])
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
            ->with('/charges/9')
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->find(9);

        $this->assertSame($payload, $result);
    }

    public function test_start_posts_to_charges(): void
    {
        $payload = ['id' => 1];

        $this->client
            ->shouldReceive('post')
            ->once()
            ->with('/charges', ['payingTeamId' => 10, 'chargePointId' => 123])
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->start(['payingTeamId' => 10, 'chargePointId' => 123]);

        $this->assertSame($payload, $result);
    }

    public function test_stop_calls_get_on_charge_stop_endpoint(): void
    {
        $payload = ['id' => 1];

        $this->client
            ->shouldReceive('get')
            ->once()
            ->with('/charges/9/stop')
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->stop(9);

        $this->assertSame($payload, $result);
    }

    public function test_delete_odometer_reading_calls_delete_with_both_ids(): void
    {
        $payload = ['id' => 1];

        $this->client
            ->shouldReceive('delete')
            ->once()
            ->with('/charges/9/odometer-readings/3')
            ->andReturn($this->buildResponse($payload));

        $result = $this->resource->deleteOdometerReading(9, 3);

        $this->assertSame($payload, $result);
    }
}
