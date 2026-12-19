<?php

namespace AlternativeAirlines\CloudflareKv;

use Illuminate\Support\ServiceProvider;

class CloudflareKvServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/cloudflare-kv.php' => config_path('cloudflare-kv.php'),
        ], 'config');
    }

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
