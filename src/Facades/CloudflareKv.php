<?php

namespace AlternativeAirlines\CloudflareKv\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static mixed listNamespaces(int $page = 1, int $perPage = 20)
 * @method static mixed createNamespace(string $title)
 * @method static mixed getNamespace(string $namespaceId)
 * @method static mixed deleteNamespace(string $namespaceId)
 * @method static mixed renameNamespace(string $namespaceId, string $newTitle)
 * @method static mixed listKeys(string $namespaceId, ?string $cursor = null, int $limit = 1000, ?string $prefix = null)
 * @method static mixed getValue(string $namespaceId, string $key)
 * @method static string getRawValue(string $namespaceId, string $key)
 * @method static mixed putValue(string $namespaceId, string $key, string|int|float|bool $value, array<array-key, mixed>|null $metadata = null, ?int $expirationTtl = null, ?int $expiration = null)
 * @method static mixed deleteValue(string $namespaceId, string $key)
 * @method static mixed putBulkValues(string $namespaceId, array<int, array{key: string, value: string, expiration?: int, expiration_ttl?: int, metadata?: mixed, base64?: bool}> $keyValues)
 * @method static mixed deleteBulkValues(string $namespaceId, array<int, string> $keys)
 * @method static mixed getMetadata(string $namespaceId, string $key)
 * @method static array<int, array{date: string, namespaceId: string, actionType: string, requests: int}> getOperationStats(string $since, string $until, ?string $namespaceId = null)
 * @method static array<int, array{date: string, namespaceId: string, keyCount: int, byteCount: int}> getStorageStats(string $since, string $until, ?string $namespaceId = null)
 *
 * @see \AlternativeAirlines\CloudflareKv\CloudflareKv
 */
class CloudflareKv extends Facade
{
    /**
     * The container binding the facade proxies to.
     */
    protected static function getFacadeAccessor(): string
    {
        return 'cloudflare-kv';
    }
}
