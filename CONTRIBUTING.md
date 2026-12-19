# Contributing

Contributions are welcome. Please open an issue to discuss larger changes before sending a pull request.

## Workflow

1. Fork the repository and create a branch from `main`.
2. Install dependencies: `composer install`.
3. Make your change and add tests for it in `tests/`. Requests are faked with `Http::fake()`, so no Cloudflare account is needed.
4. Run the tests: `composer test`.
5. Format the code: `composer format` (Laravel Pint).
6. Add a line to `CHANGELOG.md` under an `Unreleased` heading at the top (create it if it is not there).
7. Open a pull request describing what changed and why.

## Guidelines

- Keep the public API backwards compatible within a major version.
- One feature or fix per pull request.
- Follow the Laravel coding style; Pint enforces it in CI.
