# Changelog

All notable changes to `alternative-airlines/cloudflare-kv` are documented here. This project follows [Semantic Versioning](https://semver.org).

## [1.0.0]

First release, extracted from the Alternative Airlines backend. The changes below are relative to the internal `altair/cloudflare-kv` package.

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
