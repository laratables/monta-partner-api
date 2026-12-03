<?php

namespace Monta\PartnerApi;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Monta\PartnerApi\Contracts\MontaClientInterface;
use Monta\PartnerApi\Http\MontaClient;

class MontaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/monta.php',
            'monta'
        );

        $this->app->singleton(MontaClientInterface::class, function (Application $app) {
            /** @var array<string, mixed> $config */
            $config = $app['config']->get('monta');

            // null, '' or 'default' all mean the application's default cache store
            $store = $config['cache']['store'] ?? null;
            $store = in_array($store, [null, '', 'default'], true) ? null : $store;

            return new MontaClient(
                cache:  $app['cache']->store($store),
                config: $config,
            );
        });

        // Allow resolution via app('monta')
        $this->app->alias(MontaClientInterface::class, 'monta');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/monta.php' => $this->app->configPath('monta.php'),
            ], 'monta-config');
        }
    }
}
