<?php

namespace Monta\PartnerApi\Tests\Feature;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Exceptions\MontaApiException;
use Monta\PartnerApi\Exceptions\MontaAuthenticationException;
use Monta\PartnerApi\Support\MontaToken;
use Monta\PartnerApi\Tests\TestCase;

class AuthenticationFlowTest extends TestCase
{
    public function test_full_auth_and_api_call_flow(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token'    => Http::response($this->tokenPayload(), 200),
            'https://partner-api.monta.com/api/v1/charge-points' => Http::response(['data' => [['id' => 1]]], 200),
        ]);

        $client   = $this->app->make(MontaClientInterface::class);
        $response = $client->get('/charge-points');

        $this->assertTrue($response->successful());
        $this->assertSame([['id' => 1]], $response->json('data'));

        // Auth endpoint called once, then the real endpoint
        Http::assertSentCount(2);
    }

    public function test_token_is_reused_across_multiple_requests(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token'    => Http::response($this->tokenPayload(), 200),
            'https://partner-api.monta.com/api/v1/charge-points' => Http::response(['data' => []], 200),
            'https://partner-api.monta.com/api/v1/charges'       => Http::response(['data' => []], 200),
        ]);

        $client = $this->app->make(MontaClientInterface::class);
        $client->get('/charge-points');
        $client->get('/charges');

        // Auth should only be called once despite two API requests
        Http::assertSent(function ($request) {
            return $request->url() === 'https://partner-api.monta.com/api/v1/auth/token';
        });

        Http::assertSentCount(3); // 1 auth + 2 API calls
    }

    public function test_token_is_refreshed_after_cache_expiry(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token'    => Http::sequence()
                ->push($this->tokenPayload('first-token'), 200)
                ->push($this->tokenPayload('second-token'), 200),
            'https://partner-api.monta.com/api/v1/charge-points' => Http::response(['data' => []], 200),
        ]);

        $cache  = app('cache')->store('array');
        $client = $this->app->make(MontaClientInterface::class);

        // First call — fetches first-token
        $client->get('/charge-points');
        $this->assertSame('first-token', $cache->get('monta_access_token')?->accessToken);

        // Manually expire the cached token
        $expiredToken = new MontaToken('first-token', Carbon::now()->subSecond());
        $cache->put('monta_access_token', $expiredToken, 1);

        // Second call — should fetch second-token
        $client->get('/charge-points');
        $this->assertSame('second-token', $cache->get('monta_access_token')?->accessToken);
    }

    public function test_401_clears_cache_and_throws(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token'    => Http::response($this->tokenPayload(), 200),
            'https://partner-api.monta.com/api/v1/charge-points' => Http::response(['message' => 'Unauthorized'], 401),
        ]);

        $cache  = app('cache')->store('array');
        $client = $this->app->make(MontaClientInterface::class);

        $this->expectException(MontaAuthenticationException::class);

        try {
            $client->get('/charge-points');
        } finally {
            $this->assertNull($cache->get('monta_access_token'), 'Cached token should be cleared on 401');
        }
    }

    public function test_api_error_response_throws_monta_api_exception(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload(), 200),
            'https://partner-api.monta.com/api/v1/charges'    => Http::response(['message' => 'Charge point offline'], 422),
        ]);

        $client = $this->app->make(MontaClientInterface::class);

        $this->expectException(MontaApiException::class);
        $this->expectExceptionMessage('Charge point offline');

        $client->post('/charges', ['chargePointId' => 1]);
    }

    public function test_auth_failure_throws_authentication_exception(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response(['error' => 'invalid_client'], 401),
        ]);

        $client = $this->app->make(MontaClientInterface::class);

        $this->expectException(MontaAuthenticationException::class);

        $client->get('/charge-points');
    }

    public function test_all_http_verbs_include_bearer_token(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload(), 200),
            '*' => Http::response([], 200),
        ]);

        $client = $this->app->make(MontaClientInterface::class);

        $client->get('/resource');
        $client->post('/resource', []);
        $client->patch('/resource/1', []);
        $client->put('/resource/1', []);
        $client->delete('/resource/1');

        Http::assertSent(function ($request) {
            // Skip the auth call itself
            if (str_contains($request->url(), '/auth/token')) {
                return false;
            }

            return $request->hasHeader('Authorization', 'Bearer test-access-token');
        });
    }
}
