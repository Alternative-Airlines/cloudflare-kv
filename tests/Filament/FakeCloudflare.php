<?php

namespace AlternativeAirlines\CloudflareKv\Tests\Filament;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A tiny in-memory stand-in for the Cloudflare API, wired through Http::fake().
 */
class FakeCloudflare
{
    /** @var array<int, array{id: string, title: string}> */
    public array $namespaces = [
        ['id' => 'ns-1', 'title' => 'Routes'],
        ['id' => 'ns-2', 'title' => 'Secrets'],
    ];

    /** @var array<string, array<int, array<string, mixed>>> keys per namespace, as Cloudflare lists them */
    public array $keys = [
        'ns-1' => [
            ['name' => 'flights/london heathrow', 'expiration' => 1893456000, 'metadata' => ['source' => 'cms']],
            ['name' => 'home', 'metadata' => null],
        ],
        'ns-2' => [
            ['name' => 'api-key'],
        ],
    ];

    /** @var array<string, array<string, string>> raw values per namespace */
    public array $values = [
        'ns-1' => [
            'flights/london heathrow' => '{"path":"/flights/london","statusCode":301}',
            'home' => 'plain text',
        ],
        'ns-2' => ['api-key' => 'secret'],
    ];

    /** Cursor returned with the first page of keys, if any. */
    public ?string $nextCursor = null;

    /** @var array<int, array<string, mixed>> */
    public array $operations = [];

    /** @var array<int, array<string, mixed>> */
    public array $storage = [];

    public ?string $analyticsError = null;

    /** When set, listing namespaces fails with this message (e.g. a bad token). */
    public ?string $namespacesError = null;

    /**
     * Route every HTTP request in the test to this fake.
     */
    public function install(): static
    {
        Http::fake(fn (Request $request) => $this->respond($request));

        return $this;
    }

    /**
     * Answer a request the way the matching Cloudflare endpoint would.
     */
    protected function respond(Request $request)
    {
        $path = parse_url($request->url(), PHP_URL_PATH);
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        if (str_ends_with($path, '/graphql')) {
            return $this->graphql($request);
        }

        $prefix = '/client/v4/accounts/acc-123/storage/kv/namespaces';

        if ($path === $prefix) {
            if ($request->method() === 'GET' && $this->namespacesError !== null) {
                return Http::response(['success' => false, 'errors' => [['code' => 10000, 'message' => $this->namespacesError]]], 403);
            }

            if ($request->method() !== 'GET') {
                return Http::response(['success' => true, 'result' => ['id' => 'ns-new', 'title' => $request['title']]]);
            }

            // Same shape as Cloudflare: count, page, per_page and total_count, but no total_pages.
            $page = max(1, (int) ($query['page'] ?? 1));
            $perPage = max(1, (int) ($query['per_page'] ?? 20));
            $slice = array_slice($this->namespaces, ($page - 1) * $perPage, $perPage);

            return Http::response(['success' => true, 'result' => $slice, 'result_info' => [
                'count' => count($slice),
                'page' => $page,
                'per_page' => $perPage,
                'total_count' => count($this->namespaces),
            ]]);
        }

        if (preg_match('#^'.preg_quote($prefix, '#').'/([^/]+)/keys$#', $path, $m)) {
            $keys = collect($this->keys[$m[1]] ?? [])
                ->filter(fn ($key) => ! isset($query['prefix']) || str_starts_with($key['name'], $query['prefix']))
                ->values()->all();

            return Http::response([
                'success' => true,
                'result' => $keys,
                'result_info' => ['count' => count($keys), 'cursor' => isset($query['cursor']) ? '' : (string) $this->nextCursor],
            ]);
        }

        if (preg_match('#^'.preg_quote($prefix, '#').'/([^/]+)/values/(.+)$#', $path, $m)) {
            $key = rawurldecode($m[2]);

            if ($request->method() === 'GET') {
                return isset($this->values[$m[1]][$key])
                    ? Http::response($this->values[$m[1]][$key], 200, ['Content-Type' => 'application/octet-stream'])
                    : Http::response(['success' => false, 'errors' => [['code' => 10009, 'message' => 'get: key not found']]], 404);
            }

            return Http::response(['success' => true, 'result' => null]);
        }

        return Http::response(['success' => true, 'result' => null]);
    }

    /**
     * Answer an analytics query with the operations or storage rows set on the
     * fake, or with the configured error.
     */
    protected function graphql(Request $request)
    {
        if ($this->analyticsError !== null) {
            return Http::response(['data' => null, 'errors' => [['message' => $this->analyticsError]]]);
        }

        $dataset = str_contains($request['query'], 'kvStorageAdaptiveGroups') ? 'kvStorageAdaptiveGroups' : 'kvOperationsAdaptiveGroups';
        $rows = $dataset === 'kvStorageAdaptiveGroups' ? $this->storage : $this->operations;

        return Http::response(['data' => ['viewer' => ['accounts' => [[$dataset => $rows]]]], 'errors' => null]);
    }

    /**
     * The requests sent so far, optionally filtered by method and part of the URL.
     *
     * @return array<int, Request>
     */
    public function requests(?string $method = null, ?string $urlContains = null): array
    {
        return collect(Http::recorded())
            ->map(fn (array $pair) => $pair[0])
            ->filter(fn (Request $r) => ($method === null || $r->method() === $method)
                && ($urlContains === null || str_contains($r->url(), $urlContains)))
            ->values()->all();
    }
}
