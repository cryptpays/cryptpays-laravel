# Security policy

## Supported version

Security fixes are currently developed for the `0.1.x` line while it remains pre-stable.

## Reporting a vulnerability

Report suspected vulnerabilities privately to [security@cryptpays.com](mailto:security@cryptpays.com). Do not open a public issue containing an exploit, callback URL, signature, payment payload, address, transaction identifier, credential, or other sensitive evidence.

Reports should include the affected version, impact, reproducible steps using synthetic data, and any proposed mitigation. This policy does not promise a response time, remediation deadline, or bug bounty.

Do not test against production systems or real payments without explicit authorization.

## Package security boundary

This package is a Laravel adapter around `cryptpays/sdk-php`. It contains no private keys, wallet signing, blockchain broadcasting, Admin APIs, internal Node APIs, production credentials, telemetry, automatic fulfillment, migrations, or seeders.

The Merchant API is keyless. Callback URLs are capability-sensitive identifiers and must not be logged or exposed to clients. Payment logs are server-side reconciliation data only.

Callback verification must use the exact raw request bytes, exact request target, canonical method, and a configured trusted external hostname. The middleware intentionally does not trust request or forwarded host headers. JSON POST, form POST, and GET parsing occurs only after signature verification and delegates to the PHP SDK. Verification failures return a generic message without the request body, callback URL, or signature.

Public-key cache lifetimes and refresh cooldowns are bounded. Cache-lock-capable stores coordinate concurrent refreshes, and signature failure can cause only one refresh attempt per cooldown. Timestamp validation is repeated and never relaxed during refresh.

Safe read retries are explicit and bounded. Payment creation is never automatically retried.

The initial supported matrix is Laravel 12 and 13. Laravel 10 and 11 are excluded, and CI does not disable or ignore Composer security advisories.
