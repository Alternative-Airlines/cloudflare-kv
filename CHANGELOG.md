# Changelog

All notable changes to `alternative-airlines/cloudflare-kv` are documented here. This project follows [Semantic Versioning](https://semver.org).

## [1.1.1]

### Fixed
- Editing a key in the Filament plugin no longer moves its expiry in apps whose timezone isn't UTC, and no longer drops the expiry's seconds.
- The Filament plugin now loads every namespace, not just the first 100.
- Metadata that isn't a JSON object or array is rejected with a validation error instead of crashing the page.
- Editing a key whose metadata is close to Cloudflare's 1024-byte limit no longer fails validation: the limit is checked on the compact JSON that is sent, not on the pretty-printed text in the form.
- Binary values, and values too large to save through the edit form, no longer open in it (binary ones crashed it). The size limit follows Livewire's `payload.max_size`: with its 1 MB default, plain text up to about 480 KB can be edited. The viewer still shows larger values.
- The Stats chart no longer queries Cloudflare every 5 seconds.
- When namespaces can't be loaded, the Stats page says so instead of asking for the Account Analytics permission.

### Changed
- Requests to Cloudflare time out: 5 seconds to connect and 30 seconds for the whole request by default (Laravel's own default), set with `CLOUDFLARE_KV_TIMEOUT`. Decimals are allowed, and a value of zero or less falls back to 30 rather than turning the timeout off. The client takes the timeout as an optional third constructor argument.

## [1.1.0]

### Added
- Optional Filament 5 plugin, `CloudflareKvPlugin`, with Namespaces, Keys and Stats pages. It is view-only unless `->editable()` is set, and has options for access, a namespace allowlist, navigation group and sort, and hiding stats.
- `getOperationStats()` and `getStorageStats()`: daily usage and storage figures from Cloudflare's GraphQL Analytics API.
- `getRawValue()`: a value exactly as stored, without JSON decoding.
- `listNamespaces()` accepts `page` and `perPage`.

## [1.0.0]

### Changed
- Package renamed from `altair/cloudflare-kv` to `alternative-airlines/cloudflare-kv`, namespace from `Altair\CloudflareKv` to `AlternativeAirlines\CloudflareKv`.
- Requires PHP 8.2+ (was 8.5+); supports Laravel 10 to 13.
- Key names are now URL-encoded in request paths, so keys containing `/`, `?`, `#` or spaces are stored exactly as given.
- `putValue()` sends `expiration` and `expiration_ttl` as query parameters, as the Cloudflare API expects.
- `listKeys()` accepts an optional `prefix`.
- The client can be resolved by class name (`CloudflareKv::class`) as well as `cloudflare-kv`.

### Fixed
- Each call now builds a fresh HTTP request. Before, a `putValue()` call changed the content type and body format of the shared client, which then leaked into later calls on the same instance.
- `putValue()` with metadata now sends a correct `multipart/form-data` content type with its boundary.
- The service provider no longer refers to the class as `CloudflareKV`, which failed to autoload on case-sensitive file systems.
- Removed a `post-autoload-dump` script that ran `php artisan` and broke installs outside a Laravel app.
