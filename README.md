<p align="center">
  <a href="https://www.alternativeairlines.com">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="art/alternative-airlines-dark.svg">
      <img src="art/alternative-airlines-light.svg" alt="Alternative Airlines" width="260">
    </picture>
  </a>
</p>

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="art/banner-dark.png">
    <img src="art/banner-light.png" alt="cloudflare-kv: Cloudflare Workers KV for Laravel, with a Filament admin panel" width="100%">
  </picture>
</p>

# Cloudflare KV for Laravel

[![CI](https://github.com/Alternative-Airlines/cloudflare-kv/actions/workflows/slipway.yml/badge.svg)](https://github.com/Alternative-Airlines/cloudflare-kv/actions/workflows/slipway.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/alternative-airlines/cloudflare-kv.svg)](https://packagist.org/packages/alternative-airlines/cloudflare-kv)
[![License](https://img.shields.io/packagist/l/alternative-airlines/cloudflare-kv.svg)](LICENSE.md)
[![Website](https://img.shields.io/badge/website-alternativeairlines.com-blue.svg)](https://www.alternativeairlines.com)
[![LinkedIn](https://img.shields.io/badge/LinkedIn-Alternative%20Airlines-0A66C2.svg)](https://www.linkedin.com/company/alternative-airlines)

A small, dependency-light Laravel client for the [Cloudflare Workers KV](https://developers.cloudflare.com/kv/) REST API. Manage namespaces, read and write values (with metadata and expiry), list keys, run bulk writes and deletes, and read usage stats, all through Laravel's HTTP client, so `Http::fake()` works in your tests.

It also ships an optional [Filament](https://filamentphp.com) plugin, so you can browse, edit and monitor your KV data from your admin panel.


## Requirements

- PHP 8.3+
- Laravel 12 or 13
- For the Filament plugin: Filament 5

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

The API token needs the **Workers KV Storage: Edit** permission (or **Read** if you only read). Usage stats also need **Account Analytics: Read**.

Each request may take up to 30 seconds by default, uploads and downloads included, and 5 seconds to connect. To change it (decimals are allowed):

```dotenv
CLOUDFLARE_KV_TIMEOUT=60
```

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
CloudflareKv::listNamespaces();                      // page 1, 20 per page
CloudflareKv::listNamespaces(page: 2, perPage: 100);
CloudflareKv::createNamespace('my-namespace');
CloudflareKv::getNamespace($namespaceId);
CloudflareKv::renameNamespace($namespaceId, 'new-title');
CloudflareKv::deleteNamespace($namespaceId);

// Usage stats (daily, last 31 days; needs "Account Analytics: Read")
CloudflareKv::getOperationStats('2027-01-01', '2027-01-07');            // reads, writes, deletes, lists per day
CloudflareKv::getStorageStats('2027-01-06', '2027-01-07', $namespaceId); // key count and bytes per day
```

`getRawValue()` returns a value exactly as stored, without JSON decoding.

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

## Filament plugin

If your app uses [Filament 5](https://filamentphp.com), add the plugin to a panel:

```php
use AlternativeAirlines\CloudflareKv\Filament\CloudflareKvPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(CloudflareKvPlugin::make());
}
```

You get a **Cloudflare KV** navigation group with three pages:

- **Namespaces**: every namespace with its key count and size, with a link to browse its keys.
- **Keys**: choose a namespace, search by key prefix and page through its keys. Click a key to see its value (JSON is pretty-printed; values over 64 KB are cut short), metadata and expiry.
- **Stats**: reads, writes, deletes and lists per day for today, the last 7 days or the last 30 days, plus the latest key count and size of each namespace.

Key counts, sizes and stats need the **Account Analytics: Read** token permission. Without it, the pages still work and say what's missing.

### View-only by default

The plugin starts view-only. Turn on editing to create and rename namespaces, and to add, edit and delete keys (one at a time or in bulk). Every delete asks for confirmation and names the key.

```php
CloudflareKvPlugin::make()
    ->editable(fn (): bool => auth()->user()->isAdmin())
```

Editing a key keeps its current expiry unless you change it.

### Options

```php
CloudflareKvPlugin::make()
    ->editable()                                       // bool or closure, default false
    ->canAccess(fn (): bool => auth()->user()->isStaff()) // who can see the pages, default everyone in the panel
    ->namespaces(['b3c0…', '9f1e…'])                   // only these namespace IDs; others can't be opened, even by URL
    ->navigationGroup('Edge')                          // default "Cloudflare KV"; null for no group
    ->navigationSort(50)
    ->stats(false);                                    // hide the Stats page
```

The plugin uses the same `cloudflare-kv` config and token as the client.

## Testing

```bash
composer install
composer test      # PHPUnit
composer analyse   # PHPStan, level 6
composer format    # Pint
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
