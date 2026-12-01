<?php

namespace Monta\PartnerApi\Tests\Unit;

use Illuminate\Support\Facades\Http;
use Monta\PartnerApi\Exceptions\MontaApiException;
use Monta\PartnerApi\Exceptions\MontaAuthenticationException;
use Monta\PartnerApi\Http\MontaClient;
use Monta\PartnerApi\Tests\TestCase;

class MontaClientHttpTest extends TestCase
{
    /** Pre-seed a valid token so auth calls are not made during HTTP verb tests. */
    private function makeAuthenticatedClient(): MontaClient
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload(), 200),
        ]);

        $client = new MontaClient(app('cache')->store('array'), config('monta'));
        $client->refreshToken(); // seed the cache

        Http::clearResolvedInstances(); // reset recorded requests

        return $client;
    }

    // -------------------------------------------------------------------------
    // GET
    // -------------------------------------------------------------------------

    public function test_get_sends_correct_request(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake([
            'https://partner-api.monta.com/api/v1/charge-points*' => Http::response(['data' => []], 200),
        ]);

        $response = $client->get('/charge-points', ['pageSize' => 10]);

        $this->assertTrue($response->successful());

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/charge-points')
                && $request->method() === 'GET';
        });
    }

    public function test_get_includes_bearer_token_header(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::response([], 200)]);

        $client->get('/charge-points');

        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer test-access-token'));
    }

    public function test_get_includes_monta_version_header(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::response([], 200)]);

        $client->get('/charge-points');

        Http::assertSent(fn ($r) => $r->hasHeader('Monta-Version', 'v1'));
    }

    public function test_get_passes_query_parameters(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::response([], 200)]);

        $client->get('/charge-points', ['page' => 2, 'pageSize' => 25]);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'page=2')
                && str_contains($request->url(), 'pageSize=25');
        });
    }

    // -------------------------------------------------------------------------
    // POST
    // -------------------------------------------------------------------------

    public function test_post_sends_json_body(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::response(['id' => 42], 201)]);

        $response = $client->post('/charges', ['chargePointId' => 123]);

        $this->assertTrue($response->successful());

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && $request['chargePointId'] === 123;
        });
    }

    // -------------------------------------------------------------------------
    // PATCH
    // -------------------------------------------------------------------------

    public function test_patch_sends_correct_method_and_body(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::response(['id' => 1], 200)]);

        $client->patch('/charge-points/1', ['name' => 'Updated']);

        Http::assertSent(function ($request) {
            return $request->method() === 'PATCH'
                && $request['name'] === 'Updated';
        });
    }

    // -------------------------------------------------------------------------
    // PUT
    // -------------------------------------------------------------------------

    public function test_put_sends_correct_method(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::response([], 200)]);

        $client->put('/charge-points/1', ['active' => true]);

        Http::assertSent(fn ($r) => $r->method() === 'PUT');
    }

    // -------------------------------------------------------------------------
    // DELETE
    // -------------------------------------------------------------------------

    public function test_delete_sends_correct_method(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::response(null, 204)]);

        $client->delete('/webhooks/99');

        Http::assertSent(fn ($r) => $r->method() === 'DELETE');
    }

    // -------------------------------------------------------------------------
    // Error handling
    // -------------------------------------------------------------------------

    public function test_throws_monta_api_exception_on_4xx(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::response(['message' => 'Not Found'], 404)]);

        $this->expectException(MontaApiException::class);
        $this->expectExceptionMessage('Not Found');

        $client->get('/charge-points/999');
    }

    public function test_throws_monta_api_exception_on_5xx(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::response(['message' => 'Server Error'], 500)]);

        $this->expectException(MontaApiException::class);

        $client->get('/charge-points');
    }

    public function test_throws_authentication_exception_on_401_and_clears_cache(): void
    {
        $client = $this->makeAuthenticatedClient();
        $cache  = app('cache')->store('array');

        // Ensure token is cached before the 401
        $this->assertNotNull($cache->get('monta_access_token'));

        Http::fake(['*' => Http::response(['message' => 'Unauthorized'], 401)]);

        $this->expectException(MontaAuthenticationException::class);

        try {
            $client->get('/charge-points');
        } finally {
            // Cache must be cleared so the next call re-authenticates
            $this->assertNull($cache->get('monta_access_token'));
        }
    }

    public function test_api_exception_exposes_status_code(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::response(['message' => 'Unprocessable'], 422)]);

        try {
            $client->post('/charges', []);
            $this->fail('Expected MontaApiException');
        } catch (MontaApiException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
    }

    // -------------------------------------------------------------------------
    // Retries
    // -------------------------------------------------------------------------

    public function test_get_is_retried_on_5xx(): void
    {
        config()->set('monta.http.retry.times', 3);
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::sequence()
            ->push(['message' => 'Server Error'], 500)
            ->push(['data' => []], 200),
        ]);

        $response = $client->get('/charge-points');

        $this->assertTrue($response->successful());
        Http::assertSentCount(2);
    }

    public function test_get_throws_monta_api_exception_when_retries_are_exhausted(): void
    {
        config()->set('monta.http.retry.times', 3);
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::response(['message' => 'Server Error'], 500)]);

        try {
            $client->get('/charge-points');
            $this->fail('Expected MontaApiException');
        } catch (MontaApiException $e) {
            $this->assertSame(500, $e->getStatusCode());
        }

        Http::assertSentCount(3);
    }

    public function test_post_is_never_retried(): void
    {
        config()->set('monta.http.retry.times', 3);
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::response(['message' => 'Server Error'], 500)]);

        try {
            $client->post('/charges', ['chargePointId' => 123]);
            $this->fail('Expected MontaApiException');
        } catch (MontaApiException $e) {
            $this->assertSame(500, $e->getStatusCode());
        }

        Http::assertSentCount(1);
    }
}
