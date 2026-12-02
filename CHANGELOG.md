# Changelog

All notable changes to this package will be documented in this file.

## Unreleased

- Replace pre-publication installation wording with the released Packagist command and links to the official SDK guide, integrations directory, and public changelog.

## 0.1.0 - 2026-12-01

- Add Laravel 12 and 13 service-provider compatibility with advisory blocking enabled.
- Bind the official PHP SDK client with configurable PSR-18 transport and timeouts.
- Add publishable configuration and an optional facade.
- Add explicit-TTL callback public-key caching.
- Add callback middleware that verifies exact raw bytes with the PHP SDK.
- Add typed verified-callback access and secure integration guidance.
- Align JSON POST, form POST, and GET callback parsing with the finalized PHP SDK authenticated parsers.
- Add bounded, lock-coordinated public-key caching and a cooldown-limited rotation refresh.
- Add IDE facade annotations while continuing to expose the PHP SDK's native typed client contract.
- Adopt the PHP SDK's synthetic language-neutral conformance fixture for integration tests.
- Document exact HTTP 200 callback acknowledgement after transaction commit.
- Document and test the shared-UUID pending-to-confirmed lifecycle, duplicate delivery, concurrency, and rollback behavior using application-owned persistence.
- Resolve the published `cryptpays/sdk-php:^0.1.0` dependency directly through Packagist.
- Add concise quick-start, merchant examples, troubleshooting, narrowly scoped CSRF guidance, and an optional address-only QR recipe.
- Add PHPStan and Larastan level 8 analysis, PHPUnit coverage output, and Pint/analysis Composer scripts as development-only tooling.
- Expand regression coverage for public-key expiry, invalidation, malformed cache entries, lock and non-lock stores, refresh cooldowns, retrieval failures, and repeated invalid or expired callbacks.
- Add isolated SQLite lifecycle tests covering pending-first, confirmed-first, duplicates, delayed pending, rollback/retry, and application-owned confirmed-effect idempotency.
- Expand CI to Laravel 12 on PHP 8.2-8.4, Laravel 13 on PHP 8.3-8.4, lowest secure dependencies, static analysis, coverage enforcement, dependency audits, and consumer installation.
