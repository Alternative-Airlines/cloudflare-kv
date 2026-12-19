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
 * @method static mixed putValue(string $namespaceId, string $key, mixed $value, ?array $metadata = null, ?int $expirationTtl = null, ?int $expiration = null)
 * @method static mixed deleteValue(string $namespaceId, string $key)
 * @method static mixed putBulkValues(string $namespaceId, array $keyValues)
 * @method static mixed deleteBulkValues(string $namespaceId, array $keys)
 * @method static mixed getMetadata(string $namespaceId, string $key)
 * @method static array getOperationStats(string $since, string $until, ?string $namespaceId = null)
 * @method static array getStorageStats(string $since, string $until, ?string $namespaceId = null)
 *
 * @see \AlternativeAirlines\CloudflareKv\CloudflareKv
 */
class CloudflareKv extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'cloudflare-kv';
    }
}
