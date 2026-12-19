# Cloudflare KV for Laravel

[![Tests](https://github.com/Alternative-Airlines/cloudflare-kv/actions/workflows/tests.yml/badge.svg)](https://github.com/Alternative-Airlines/cloudflare-kv/actions/workflows/tests.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/alternative-airlines/cloudflare-kv.svg)](https://packagist.org/packages/alternative-airlines/cloudflare-kv)
[![License](https://img.shields.io/packagist/l/alternative-airlines/cloudflare-kv.svg)](LICENSE.md)

A small, dependency-light Laravel client for the [Cloudflare Workers KV](https://developers.cloudflare.com/kv/) REST API. Manage namespaces, read and write values (with metadata and expiry), list keys and run bulk writes and deletes, all through Laravel's HTTP client, so `Http::fake()` works in your tests.

Built and used in production at [Alternative Airlines](https://www.alternativeairlines.com), where it keeps a Cloudflare Worker's routing table in sync with our CMS.

## Requirements

- PHP 8.2+
- Laravel 10, 11, 12 or 13

## Installation

```bash
composer require alternative-airlines/cloudflare-kv
```

The service provider and the `CloudflareKv` facade are registered automatically.

## Configuration

Add your credentials to `.env`:

```dotenv
CLOUDFLARE_ACCOUNT_ID=your-account-id
CLOUDFLARE_BEARER_TOKEN=your-api-token
CLOUDFLARE_NAMESPACE_ID=your-default-namespace-id
```

The API token needs the **Workers KV Storage: Edit** permission (or **Read** if you only read).

`CLOUDFLARE_NAMESPACE_ID` is optional. The client takes the namespace on every call, so this value is there for your own code to read with `config('cloudflare-kv.namespace_id')`.

To publish the config file:

```bash
php artisan vendor:publish --provider="AlternativeAirlines\CloudflareKv\CloudflareKvServiceProvider" --tag=config
```

## Usage

Use the facade, or inject `AlternativeAirlines\CloudflareKv\CloudflareKv`, which is bound as a singleton.

```php
use AlternativeAirlines\CloudflareKv\Facades\CloudflareKv;

$namespaceId = config('cloudflare-kv.namespace_id');

// Values
CloudflareKv::putValue($namespaceId, 'greeting', 'hello');
CloudflareKv::getValue($namespaceId, 'greeting');      // "hello"
CloudflareKv::deleteValue($namespaceId, 'greeting');

// Values with metadata and expiry
CloudflareKv::putValue(
    $namespaceId,
    'session:abc',
    json_encode(['user' => 42]),
    metadata: ['source' => 'api'],
    expirationTtl: 3600,          // seconds from now (minimum 60)
);
CloudflareKv::putValue($namespaceId, 'promo', 'on', expiration: now()->addDay()->timestamp);
CloudflareKv::getMetadata($namespaceId, 'session:abc');

// Keys
CloudflareKv::listKeys($namespaceId);                              // first 1000 keys
CloudflareKv::listKeys($namespaceId, cursor: $cursor, limit: 100, prefix: 'session:');

// Bulk (up to 10,000 pairs per request)
CloudflareKv::putBulkValues($namespaceId, [
    ['key' => 'a', 'value' => '1'],
    ['key' => 'b', 'value' => '2', 'expiration_ttl' => 600],
]);
CloudflareKv::deleteBulkValues($namespaceId, ['a', 'b']);

// Namespaces
CloudflareKv::listNamespaces();
CloudflareKv::createNamespace('my-namespace');
CloudflareKv::getNamespace($namespaceId);
CloudflareKv::renameNamespace($namespaceId, 'new-title');
CloudflareKv::deleteNamespace($namespaceId);
```

Key names are URL-encoded for you, so keys such as `flights/london` or `a key?` are stored exactly as written.

### Return values

Each method returns Cloudflare's decoded JSON response as an array. `getValue()` returns the stored value: if the value is itself valid JSON it is decoded, otherwise you get the raw string.

### Errors

Any failed request throws `AlternativeAirlines\CloudflareKv\Exceptions\CloudflareKvException`. Its message is Cloudflare's error message when there is one, its code is the HTTP status, and `getResponse()` returns the full response.

```php
use AlternativeAirlines\CloudflareKv\Exceptions\CloudflareKvException;

try {
    CloudflareKv::getValue($namespaceId, 'missing');
} catch (CloudflareKvException $e) {
    $e->getCode();            // 404
    $e->getMessage();         // "get: key not found"
    $e->getResponse()?->json();
}
```

### Testing your app

Requests go through Laravel's HTTP client, so you can fake them:

```php
Http::fake([
    'api.cloudflare.com/*' => Http::response(['success' => true, 'result' => null]),
]);
```

## Testing

```bash
composer install
composer test
```

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).

## Security

To report a vulnerability, see [SECURITY.md](SECURITY.md). Please don't open a public issue.

## Credits

- Usama Munir, [Alternative Airlines](https://github.com/Alternative-Airlines)
- [All contributors](../../contributors)

## License

The MIT License (MIT). See [LICENSE.md](LICENSE.md).
