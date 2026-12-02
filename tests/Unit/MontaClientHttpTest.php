<?php

namespace Monta\PartnerApi\Tests\Unit;

use Illuminate\Http\Client\ConnectionException;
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

        $response = $client->get('/charge-points', ['perPage' => 10]);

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

        $client->get('/charge-points', ['page' => 2, 'perPage' => 25]);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'page=2')
                && str_contains($request->url(), 'perPage=25');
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

    public function test_get_is_retried_on_429(): void
    {
        config()->set('monta.http.retry.times', 3);
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::sequence()
            ->push(['message' => 'Too Many Requests'], 429, ['Retry-After' => '0'])
            ->push(['data' => []], 200),
        ]);

        $this->assertTrue($client->get('/charge-points')->successful());
        Http::assertSentCount(2);
    }

    public function test_post_is_not_retried_on_429(): void
    {
        config()->set('monta.http.retry.times', 3);
        $client = $this->makeAuthenticatedClient();

        Http::fake(['*' => Http::response(['message' => 'Too Many Requests'], 429)]);

        try {
            $client->post('/charges', ['payingTeamId' => 10, 'chargePointId' => 123]);
            $this->fail('Expected MontaApiException');
        } catch (MontaApiException $e) {
            $this->assertSame(429, $e->getStatusCode());
        }

        Http::assertSentCount(1);
    }

    public function test_get_is_retried_after_a_connection_error(): void
    {
        config()->set('monta.http.retry.times', 3);
        $client = $this->makeAuthenticatedClient();

        $attempts = 0;
        Http::fake(['*' => function () use (&$attempts) {
            if (++$attempts === 1) {
                throw new ConnectionException('Connection timed out');
            }

            return Http::response(['data' => []], 200);
        }]);

        $this->assertTrue($client->get('/charge-points')->successful());
        $this->assertSame(2, $attempts);
    }

    // -------------------------------------------------------------------------
    // 401 recovery
    // -------------------------------------------------------------------------

    public function test_401_refreshes_the_token_and_resends_once(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token'     => Http::response($this->tokenPayload('fresh-token'), 200),
            'https://partner-api.monta.com/api/v1/charge-points*' => Http::sequence()
                ->push(['message' => 'Unauthorized'], 401)
                ->push(['data' => []], 200),
        ]);

        $response = $client->get('/charge-points');

        $this->assertTrue($response->successful());
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/auth/token'));
        Http::assertSentCount(3); // 401, token refresh, retry
    }

    public function test_post_is_resent_once_after_401(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload('fresh-token'), 200),
            'https://partner-api.monta.com/api/v1/charges'    => Http::sequence()
                ->push(['message' => 'Unauthorized'], 401)
                ->push(['id' => 42], 201),
        ]);

        $response = $client->post('/charges', ['payingTeamId' => 10, 'chargePointId' => 123]);

        $this->assertSame(42, $response->json('id'));
        Http::assertSentCount(3);
    }

    public function test_second_401_throws_without_further_retries(): void
    {
        $client = $this->makeAuthenticatedClient();

        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token'     => Http::response($this->tokenPayload(), 200),
            'https://partner-api.monta.com/api/v1/charge-points*' => Http::response(['message' => 'Unauthorized'], 401),
        ]);

        try {
            $client->get('/charge-points');
            $this->fail('Expected MontaAuthenticationException');
        } catch (MontaAuthenticationException) {
            Http::assertSentCount(3); // 401, token refresh, one retry — no loop
        }
    }
}
