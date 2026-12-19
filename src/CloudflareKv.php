<?php

namespace AlternativeAirlines\CloudflareKv;

use AlternativeAirlines\CloudflareKv\Exceptions\CloudflareKvException;
use GuzzleHttp\Psr7\MultipartStream;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class CloudflareKv
{
    protected string $baseUrl = 'https://api.cloudflare.com/client/v4';

    /** Seconds allowed to open a connection to Cloudflare. */
    public const CONNECT_TIMEOUT = 5;

    public function __construct(
        protected string $accountId,
        protected string $token,
        protected int $timeout = 15,
    ) {}

    /**
     * A fresh request for every call, so that the body format and
     * content type of one call never leak into the next.
     */
    protected function http(): PendingRequest
    {
        return Http::withToken($this->token)
            ->acceptJson()
            ->connectTimeout(self::CONNECT_TIMEOUT)
            ->timeout($this->timeout)
            ->baseUrl($this->baseUrl);
    }

    /**
     * Run a request and return the successful response.
     *
     * @throws CloudflareKvException
     */
    protected function send(callable $request, string $errorMessage): Response
    {
        try {
            /** @var Response $response */
            $response = $request();
        } catch (\Exception $e) {
            throw new CloudflareKvException($errorMessage.': '.$e->getMessage(), null, 0, $e);
        }

        if (! $response->successful()) {
            throw CloudflareKvException::fromResponse($response, $errorMessage);
        }

        return $response;
    }

    /**
     * @throws CloudflareKvException
     */
    protected function handleRequest(callable $request, string $errorMessage): mixed
    {
        $response = $this->send($request, $errorMessage);

        return $response->json() ?? $response->body();
    }

    protected function endpoint(string $path): string
    {
        return "/accounts/{$this->accountId}/storage/kv{$path}";
    }

    /**
     * Key names must be URL-encoded in the path (Cloudflare decodes them),
     * so keys containing "/", "?", "#" or spaces are stored as given.
     */
    protected function encodeKey(string $key): string
    {
        return rawurlencode($key);
    }

    /**
     * @param  string|int|float|bool  $value
     * @param  array<array-key, mixed>|null  $metadata
     */
    public function putValue(string $namespaceId, string $key, $value, ?array $metadata = null, ?int $expirationTtl = null, ?int $expiration = null): mixed
    {
        return $this->handleRequest(function () use ($namespaceId, $key, $value, $metadata, $expirationTtl, $expiration) {
            $endpoint = $this->endpoint("/namespaces/{$namespaceId}/values/{$this->encodeKey($key)}");

            if ($metadata || $expirationTtl || $expiration) {
                // Cloudflare takes expiry as query parameters, and value + metadata as multipart fields.
                $query = array_filter([
                    'expiration_ttl' => $expirationTtl,
                    'expiration' => $expiration,
                ]);

                if ($query) {
                    $endpoint .= '?'.http_build_query($query);
                }

                $parts = [['name' => 'value', 'contents' => (string) $value]];

                if ($metadata) {
                    $parts[] = ['name' => 'metadata', 'contents' => json_encode($metadata)];
                }

                // Build the stream ourselves so the Content-Type carries the boundary.
                $body = new MultipartStream($parts);

                return $this->http()
                    ->withBody($body, 'multipart/form-data; boundary='.$body->getBoundary())
                    ->put($endpoint);
            }

            return $this->http()
                ->withBody((string) $value, 'text/plain')
                ->put($endpoint);
        }, "Failed to put value for key: {$key}");
    }

    public function listNamespaces(int $page = 1, int $perPage = 20): mixed
    {
        return $this->handleRequest(
            fn () => $this->http()->get($this->endpoint('/namespaces'), [
                'page' => $page,
                'per_page' => $perPage,
            ]),
            'Failed to list namespaces'
        );
    }

    public function createNamespace(string $title): mixed
    {
        return $this->handleRequest(
            fn () => $this->http()->post($this->endpoint('/namespaces'), ['title' => $title]),
            "Failed to create namespace: {$title}"
        );
    }

    public function getNamespace(string $namespaceId): mixed
    {
        return $this->handleRequest(
            fn () => $this->http()->get($this->endpoint("/namespaces/{$namespaceId}")),
            "Failed to get namespace: {$namespaceId}"
        );
    }

    public function deleteNamespace(string $namespaceId): mixed
    {
        return $this->handleRequest(
            fn () => $this->http()->delete($this->endpoint("/namespaces/{$namespaceId}")),
            "Failed to delete namespace: {$namespaceId}"
        );
    }

    public function renameNamespace(string $namespaceId, string $newTitle): mixed
    {
        return $this->handleRequest(
            fn () => $this->http()->put($this->endpoint("/namespaces/{$namespaceId}"), ['title' => $newTitle]),
            "Failed to rename namespace: {$namespaceId}"
        );
    }

    public function listKeys(string $namespaceId, ?string $cursor = null, int $limit = 1000, ?string $prefix = null): mixed
    {
        return $this->handleRequest(function () use ($namespaceId, $cursor, $limit, $prefix) {
            $query = array_filter([
                'cursor' => $cursor,
                'limit' => $limit,
                'prefix' => $prefix,
            ]);

            return $this->http()->get($this->endpoint("/namespaces/{$namespaceId}/keys"), $query);
        }, "Failed to list keys for namespace: {$namespaceId}");
    }

    public function getValue(string $namespaceId, string $key): mixed
    {
        return $this->handleRequest(
            fn () => $this->http()->get($this->endpoint("/namespaces/{$namespaceId}/values/{$this->encodeKey($key)}")),
            "Failed to get value for key: {$key}"
        );
    }

    /**
     * The stored value exactly as Cloudflare returns it, without JSON decoding.
     */
    public function getRawValue(string $namespaceId, string $key): string
    {
        return $this->send(
            fn () => $this->http()->get($this->endpoint("/namespaces/{$namespaceId}/values/{$this->encodeKey($key)}")),
            "Failed to get value for key: {$key}"
        )->body();
    }

    public function deleteValue(string $namespaceId, string $key): mixed
    {
        return $this->handleRequest(
            fn () => $this->http()->delete($this->endpoint("/namespaces/{$namespaceId}/values/{$this->encodeKey($key)}")),
            "Failed to delete value for key: {$key}"
        );
    }

    /**
     * @param  array<int, array{key: string, value: string, expiration?: int, expiration_ttl?: int, metadata?: mixed, base64?: bool}>  $keyValues
     */
    public function putBulkValues(string $namespaceId, array $keyValues): mixed
    {
        return $this->handleRequest(
            fn () => $this->http()->put($this->endpoint("/namespaces/{$namespaceId}/bulk"), $keyValues),
            "Failed to put bulk values for namespace: {$namespaceId}"
        );
    }

    /**
     * @param  array<int, string>  $keys
     */
    public function deleteBulkValues(string $namespaceId, array $keys): mixed
    {
        return $this->handleRequest(
            fn () => $this->http()->post($this->endpoint("/namespaces/{$namespaceId}/bulk/delete"), $keys),
            "Failed to delete bulk values for namespace: {$namespaceId}"
        );
    }

    public function getMetadata(string $namespaceId, string $key): mixed
    {
        return $this->handleRequest(
            fn () => $this->http()->get($this->endpoint("/namespaces/{$namespaceId}/metadata/{$this->encodeKey($key)}")),
            "Failed to get metadata for key: {$key}"
        );
    }

    /**
     * Daily read, write, delete and list counts from the GraphQL Analytics API.
     * Needs the "Account Analytics: Read" token permission. Data is kept for 31 days.
     *
     * @param  string  $since  Y-m-d
     * @param  string  $until  Y-m-d
     * @return array<int, array{date: string, namespaceId: string, actionType: string, requests: int}>
     *
     * @throws CloudflareKvException
     */
    public function getOperationStats(string $since, string $until, ?string $namespaceId = null): array
    {
        $rows = $this->analyticsQuery(
            'kvOperationsAdaptiveGroups',
            'orderBy: [date_ASC]',
            'sum { requests } dimensions { date namespaceId actionType }',
            $since,
            $until,
            $namespaceId,
            'Failed to get KV operation stats'
        );

        return array_map(fn (array $row): array => [
            'date' => (string) ($row['dimensions']['date'] ?? ''),
            'namespaceId' => (string) ($row['dimensions']['namespaceId'] ?? ''),
            'actionType' => (string) ($row['dimensions']['actionType'] ?? ''),
            'requests' => (int) ($row['sum']['requests'] ?? 0),
        ], $rows);
    }

    /**
     * Daily key count and stored bytes per namespace from the GraphQL Analytics API.
     * Needs the "Account Analytics: Read" token permission.
     *
     * @param  string  $since  Y-m-d
     * @param  string  $until  Y-m-d
     * @return array<int, array{date: string, namespaceId: string, keyCount: int, byteCount: int}>
     *
     * @throws CloudflareKvException
     */
    public function getStorageStats(string $since, string $until, ?string $namespaceId = null): array
    {
        $rows = $this->analyticsQuery(
            'kvStorageAdaptiveGroups',
            'orderBy: [date_DESC]',
            'max { keyCount byteCount } dimensions { date namespaceId }',
            $since,
            $until,
            $namespaceId,
            'Failed to get KV storage stats'
        );

        return array_map(fn (array $row): array => [
            'date' => (string) ($row['dimensions']['date'] ?? ''),
            'namespaceId' => (string) ($row['dimensions']['namespaceId'] ?? ''),
            'keyCount' => (int) ($row['max']['keyCount'] ?? 0),
            'byteCount' => (int) ($row['max']['byteCount'] ?? 0),
        ], $rows);
    }

    /**
     * @return array<int, array<string, mixed>>
     *
     * @throws CloudflareKvException
     */
    protected function analyticsQuery(string $dataset, string $orderBy, string $fields, string $since, string $until, ?string $namespaceId, string $errorMessage): array
    {
        $namespaceFilter = $namespaceId !== null ? ', namespaceId: $namespaceId' : '';
        $namespaceVariable = $namespaceId !== null ? ', $namespaceId: string' : '';

        $query = <<<GRAPHQL
            query (\$accountTag: string!, \$start: Date, \$end: Date{$namespaceVariable}) {
              viewer {
                accounts(filter: { accountTag: \$accountTag }) {
                  {$dataset}(
                    filter: { date_geq: \$start, date_leq: \$end{$namespaceFilter} }
                    limit: 10000
                    {$orderBy}
                  ) {
                    {$fields}
                  }
                }
              }
            }
            GRAPHQL;

        $variables = array_filter([
            'accountTag' => $this->accountId,
            'start' => $since,
            'end' => $until,
            'namespaceId' => $namespaceId,
        ], fn ($value) => $value !== null);

        $response = $this->send(
            fn () => $this->http()->post('/graphql', ['query' => $query, 'variables' => $variables]),
            $errorMessage
        );

        /** @var array<int, array{message?: string}>|null $errors */
        $errors = $response->json('errors');

        if (! empty($errors)) {
            $messages = collect($errors)->pluck('message')->filter()->join(', ');

            throw new CloudflareKvException($messages ?: $errorMessage, $response, $response->status());
        }

        return $response->json("data.viewer.accounts.0.{$dataset}") ?? [];
    }
}
