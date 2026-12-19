<?php

namespace AlternativeAirlines\CloudflareKv\Tests;

use AlternativeAirlines\CloudflareKv\CloudflareKv;
use AlternativeAirlines\CloudflareKv\Exceptions\CloudflareKvException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class AnalyticsTest extends TestCase
{
    /**
     * The client the tests call, built from the test config.
     */
    private function kv(): CloudflareKv
    {
        return $this->app->make(CloudflareKv::class);
    }

    public function test_it_queries_operation_stats_for_all_namespaces(): void
    {
        Http::fake(['*' => Http::response(['data' => ['viewer' => ['accounts' => [[
            'kvOperationsAdaptiveGroups' => [
                ['sum' => ['requests' => 12], 'dimensions' => ['date' => '2026-12-18', 'namespaceId' => 'ns-1', 'actionType' => 'read']],
                ['sum' => ['requests' => 3], 'dimensions' => ['date' => '2026-12-18', 'namespaceId' => 'ns-1', 'actionType' => 'write']],
            ],
        ]]]], 'errors' => null])]);

        $rows = $this->kv()->getOperationStats('2026-12-12', '2026-12-18');

        $this->assertSame([
            ['date' => '2026-12-18', 'namespaceId' => 'ns-1', 'actionType' => 'read', 'requests' => 12],
            ['date' => '2026-12-18', 'namespaceId' => 'ns-1', 'actionType' => 'write', 'requests' => 3],
        ], $rows);

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && $request->url() === 'https://api.cloudflare.com/client/v4/graphql'
                && str_contains($request['query'], 'kvOperationsAdaptiveGroups')
                && ! str_contains($request['query'], 'namespaceId: $namespaceId')
                && $request['variables'] === ['accountTag' => 'acc-123', 'start' => '2026-12-12', 'end' => '2026-12-18'];
        });
    }

    public function test_it_filters_operation_stats_by_namespace(): void
    {
        Http::fake(['*' => Http::response(['data' => ['viewer' => ['accounts' => [['kvOperationsAdaptiveGroups' => []]]]]])]);

        $this->assertSame([], $this->kv()->getOperationStats('2026-12-18', '2026-12-18', 'ns-9'));

        Http::assertSent(fn (Request $request) => str_contains($request['query'], 'namespaceId: $namespaceId')
            && str_contains($request['query'], '$namespaceId: string')
            && $request['variables']['namespaceId'] === 'ns-9');
    }

    public function test_it_maps_storage_stats(): void
    {
        Http::fake(['*' => Http::response(['data' => ['viewer' => ['accounts' => [[
            'kvStorageAdaptiveGroups' => [
                ['max' => ['keyCount' => 120, 'byteCount' => 4096], 'dimensions' => ['date' => '2026-12-18', 'namespaceId' => 'ns-1']],
            ],
        ]]]]])]);

        $this->assertSame(
            [['date' => '2026-12-18', 'namespaceId' => 'ns-1', 'keyCount' => 120, 'byteCount' => 4096]],
            $this->kv()->getStorageStats('2026-12-17', '2026-12-18')
        );

        Http::assertSent(fn (Request $request) => str_contains($request['query'], 'kvStorageAdaptiveGroups')
            && str_contains($request['query'], 'max { keyCount byteCount }'));
    }

    public function test_graphql_errors_throw_with_their_message(): void
    {
        Http::fake(['*' => Http::response([
            'data' => null,
            'errors' => [['message' => 'not authorized for that account']],
        ])]);

        $this->expectException(CloudflareKvException::class);
        $this->expectExceptionMessage('not authorized for that account');

        $this->kv()->getStorageStats('2026-12-17', '2026-12-18');
    }
}
