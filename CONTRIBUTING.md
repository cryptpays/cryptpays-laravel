# Contributing to the CryptPays Laravel SDK

Thank you for helping improve the official Laravel integration for the CryptPays PHP SDK.

## Scope

This package is a framework adapter. Core Merchant API transport, typed contracts, decimal handling, response parsing, retry decisions, and RSA-SHA256 callback verification belong in `cryptpays/sdk-php` and must not be duplicated here.

Do not add Admin or private gateway endpoints, wallet keys, signing, blockchain broadcasting, production credentials, telemetry, automatic payment fulfilment, mandatory merchant migrations, or undocumented financial behavior.

## Development setup

Use PHP 8.2 or newer and Composer 2:

```bash
composer install
```

Composer resolves `cryptpays/sdk-php:^0.1.0` from Packagist. Tests must remain deterministic and offline, using mocked HTTP responses, synthetic addresses, synthetic callback data, and synthetic public verification keys.

## Required checks

Run these checks before submitting a change:

```bash
composer validate --strict
composer test
composer analyse
composer format:check
composer test:coverage
composer test:coverage:check
composer audit --locked
```

Changes to callback middleware, trusted hostname handling, public-key caching, refresh behavior, or verified callback context require focused regression tests. Preserve exact raw-body and request-target verification, strict timestamp validation, bounded refresh behavior, and exact HTTP 200 acknowledgement after application persistence.

## Compatibility and application boundaries

Maintain the documented Laravel 12/PHP 8.2+ and Laravel 13/PHP 8.3+ matrix. Laravel-specific convenience should remain thin and expose the core PHP SDK's typed objects and exceptions directly.

The merchant application owns database schema, transactional idempotency, order validation, fulfilment, and trusted proxy configuration. Do not add automatic credits, fulfilment, refunds, or application-specific persistence to this package.

## Pull requests

Keep pull requests focused. Explain the verified contract or defect, security implications, compatibility impact, and tests added. Do not commit `vendor/`, Composer lockfiles, coverage output, caches, environment files, credentials, local repository overlays, or absolute paths.

By contributing, you agree that your contribution may be distributed under this repository's MIT license.

## Security reports

Do not report vulnerabilities through public issues or pull requests. Follow [SECURITY.md](SECURITY.md) and send sensitive details privately.
