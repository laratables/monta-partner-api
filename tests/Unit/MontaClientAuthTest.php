<?php

namespace Monta\PartnerApi\Tests\Unit;

use Carbon\Carbon;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Support\Facades\Http;
use Monta\PartnerApi\Exceptions\MontaAuthenticationException;
use Monta\PartnerApi\Http\MontaClient;
use Monta\PartnerApi\Support\MontaToken;
use Monta\PartnerApi\Tests\TestCase;

class MontaClientAuthTest extends TestCase
{
    private function makeClient(array $configOverrides = []): MontaClient
    {
        $config = array_merge(config('monta'), $configOverrides);

        return new MontaClient(
            cache:  app('cache')->store('array'),
            config: $config,
        );
    }

    public function test_refresh_token_posts_credentials_to_auth_endpoint(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload(), 200),
        ]);

        $client = $this->makeClient();
        $token  = $client->refreshToken();

        $this->assertSame('test-access-token', $token);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://partner-api.monta.com/api/v1/auth/token'
                && $request['clientId']     === 'test-client-id'
                && $request['clientSecret'] === 'test-client-secret';
        });
    }

    public function test_refresh_token_sends_monta_version_header(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload(), 200),
        ]);

        $this->makeClient()->refreshToken();

        Http::assertSent(fn ($r) => $r->hasHeader('Monta-Version', 'v1'));
    }

    public function test_refresh_token_stores_token_in_cache(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload(), 200),
        ]);

        $cache  = app('cache')->store('array');
        $client = new MontaClient($cache, config('monta'));
        $client->refreshToken();

        $cached = $cache->get('monta_access_token');
        $this->assertInstanceOf(MontaToken::class, $cached);
        $this->assertSame('test-access-token', $cached->accessToken);
    }

    public function test_get_access_token_returns_cached_token_without_http_call(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload('fresh'), 200),
        ]);

        $cache     = app('cache')->store('array');
        $freshToken = new MontaToken('cached-token', Carbon::now()->addHour());
        $cache->put('monta_access_token', $freshToken, 3600);

        $client = new MontaClient($cache, config('monta'));
        $result = $client->getAccessToken();

        $this->assertSame('cached-token', $result);
        Http::assertNothingSent();
    }

    public function test_get_access_token_fetches_new_token_when_cache_is_empty(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload(), 200),
        ]);

        $token = $this->makeClient()->getAccessToken();

        $this->assertSame('test-access-token', $token);
        Http::assertSentCount(1);
    }

    public function test_get_access_token_refreshes_when_cached_token_is_expired(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload('new-token'), 200),
        ]);

        $cache = app('cache')->store('array');
        // Store an already-expired token
        $expiredToken = new MontaToken('old-token', Carbon::now()->subMinute());
        $cache->put('monta_access_token', $expiredToken, 1);

        $client = new MontaClient($cache, config('monta'));
        $result = $client->getAccessToken();

        $this->assertSame('new-token', $result);
    }

    public function test_get_access_token_refreshes_within_buffer_seconds(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload('refreshed'), 200),
        ]);

        $cache = app('cache')->store('array');
        // Token technically not expired, but within the 30 s buffer
        $soonExpiring = new MontaToken('almost-expired', Carbon::now()->addSeconds(15));
        $cache->put('monta_access_token', $soonExpiring, 15);

        $client = new MontaClient($cache, config('monta'));
        $result = $client->getAccessToken();

        $this->assertSame('refreshed', $result);
    }

    public function test_refresh_token_throws_on_non_2xx_response(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response(['error' => 'invalid_client'], 401),
        ]);

        $this->expectException(MontaAuthenticationException::class);
        $this->expectExceptionMessageMatches('/401/');

        $this->makeClient()->refreshToken();
    }

    public function test_refresh_token_throws_on_500_response(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response('Internal Server Error', 500),
        ]);

        $this->expectException(MontaAuthenticationException::class);

        $this->makeClient()->refreshToken();
    }

    // -------------------------------------------------------------------------
    // Token fetch lock
    // -------------------------------------------------------------------------

    public function test_token_fetch_lock_is_released_afterwards(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload(), 200),
        ]);

        $this->makeClient()->getAccessToken();

        $lock = app('cache')->store('array')->lock('monta_access_token:lock', 10);
        $this->assertTrue($lock->get(), 'Lock should be free after the token is fetched');
        $lock->release();
    }

    public function test_falls_back_to_unlocked_fetch_when_store_has_no_locks(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload('no-lock-token'), 200),
        ]);

        // A store that does not implement LockProvider
        $store = \Mockery::mock(Store::class);
        $store->shouldReceive('get')->andReturn(null);
        $store->shouldReceive('put')->once()->andReturn(true);

        $client = new MontaClient(cache: new Repository($store), config: config('monta'));

        $this->assertSame('no-lock-token', $client->getAccessToken());
    }
}
