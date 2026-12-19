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
                static::timeoutFrom($app['config']->get('cloudflare-kv.timeout')),
            );
        });

        $this->app->alias('cloudflare-kv', CloudflareKv::class);
    }

    /**
     * The configured timeout as a number of seconds. Env values arrive as
     * strings, and anything that isn't a positive number falls back to the
     * default rather than turning the timeout off.
     */
    protected static function timeoutFrom(mixed $value): int|float
    {
        return is_numeric($value) && $value > 0 ? $value + 0 : CloudflareKv::DEFAULT_TIMEOUT;
    }
}
