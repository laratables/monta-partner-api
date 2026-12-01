<?php

namespace Monta\PartnerApi\Tests;

use Monta\PartnerApi\MontaServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [MontaServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('monta.client_id',     'test-client-id');
        $app['config']->set('monta.client_secret',  'test-client-secret');
        $app['config']->set('monta.base_url',       'https://partner-api.monta.com/api/v1');
        $app['config']->set('monta.version',        'v1');
        $app['config']->set('monta.cache.store',    'array');
        $app['config']->set('monta.cache.key',      'monta_access_token');
        $app['config']->set('monta.cache.ttl_buffer_seconds', 30);
        $app['config']->set('monta.http.timeout',   30);
        $app['config']->set('monta.http.connect_timeout', 10);
        $app['config']->set('monta.http.retry.times', 1);
        $app['config']->set('monta.http.retry.sleep', 0);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('cache.stores.array', ['driver' => 'array']);
    }

    /**
     * Build a minimal MontaToken-shaped response payload.
     *
     * @return array<string, mixed>
     */
    protected function tokenPayload(string $token = 'test-access-token', int $expiresIn = 3600): array
    {
        return [
            'accessToken' => $token,
            'expiresIn'   => $expiresIn,
        ];
    }
}
