<?php

namespace AlternativeAirlines\CloudflareKv;

use Illuminate\Support\ServiceProvider;

class CloudflareKvServiceProvider extends ServiceProvider
{
    /**
     * Let apps publish the config file with vendor:publish --tag=config.
     */
    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/cloudflare-kv.php' => config_path('cloudflare-kv.php'),
        ], 'config');
    }

    /**
     * Merge the default config and bind the client as a singleton, by name and by
     * class, built from the cloudflare-kv config.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cloudflare-kv.php', 'cloudflare-kv');

        $this->app->singleton('cloudflare-kv', function ($app) {
            return new CloudflareKv(
                (string) $app['config']->get('cloudflare-kv.account_id'),
                (string) $app['config']->get('cloudflare-kv.bearer_token'),
                (int) $app['config']->get('cloudflare-kv.timeout', 15),
            );
        });

        $this->app->alias('cloudflare-kv', CloudflareKv::class);
    }
}
