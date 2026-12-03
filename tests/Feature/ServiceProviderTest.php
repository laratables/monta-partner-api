<?php

namespace Monta\PartnerApi\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Facades\Monta;
use Monta\PartnerApi\Http\MontaClient;
use Monta\PartnerApi\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ServiceProviderTest extends TestCase
{
    public function test_client_is_bound_in_container(): void
    {
        $client = $this->app->make(MontaClientInterface::class);

        $this->assertInstanceOf(MontaClient::class, $client);
    }

    public function test_client_is_a_singleton(): void
    {
        $a = $this->app->make(MontaClientInterface::class);
        $b = $this->app->make(MontaClientInterface::class);

        $this->assertSame($a, $b);
    }

    public function test_client_is_resolvable_via_alias(): void
    {
        $client = $this->app->make('monta');

        $this->assertInstanceOf(MontaClient::class, $client);
    }

    #[DataProvider('defaultCacheStoreValues')]
    public function test_default_cache_store_values_use_the_app_default_store(?string $store): void
    {
        config(['monta.cache.store' => $store]);
        $this->app->forgetInstance(MontaClientInterface::class);

        $this->assertInstanceOf(MontaClient::class, $this->app->make(MontaClientInterface::class));
    }

    public static function defaultCacheStoreValues(): array
    {
        return [
            'null'    => [null],
            'empty'   => [''],
            'default' => ['default'],
        ];
    }

    public function test_config_is_merged(): void
    {
        $this->assertSame('test-client-id',     config('monta.client_id'));
        $this->assertSame('test-client-secret',  config('monta.client_secret'));
        $this->assertSame('https://partner-api.monta.com/api/v1', config('monta.base_url'));
        $this->assertSame('v1',          config('monta.version'));
    }

    public function test_facade_resolves_to_correct_implementation(): void
    {
        $this->assertInstanceOf(MontaClient::class, Monta::getFacadeRoot());
    }

    public function test_facade_get_makes_authenticated_request(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token'   => Http::response($this->tokenPayload(), 200),
            'https://partner-api.monta.com/api/v1/charge-points' => Http::response(['data' => []], 200),
        ]);

        $response = Monta::get('/charge-points');

        $this->assertTrue($response->successful());
        $this->assertSame(['data' => []], $response->json());
    }

    public function test_facade_post_makes_authenticated_request(): void
    {
        Http::fake([
            'https://partner-api.monta.com/api/v1/auth/token' => Http::response($this->tokenPayload(), 200),
            'https://partner-api.monta.com/api/v1/charges'    => Http::response(['id' => 1], 201),
        ]);

        $response = Monta::post('/charges', ['chargePointId' => 5]);

        $this->assertTrue($response->successful());
    }
}
