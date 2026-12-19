<?php

namespace AlternativeAirlines\CloudflareKv\Tests;

use AlternativeAirlines\CloudflareKv\CloudflareKvServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [CloudflareKvServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cloudflare-kv.account_id', 'acc-123');
        $app['config']->set('cloudflare-kv.bearer_token', 'secret-token');
        $app['config']->set('cloudflare-kv.namespace_id', 'ns-1');
    }
}
