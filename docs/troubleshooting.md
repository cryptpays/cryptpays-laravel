# Troubleshooting

## Callback returns HTTP 401

The signature or freshness check failed. Verify all of the following without logging the signed payload or callback URL:

- `CRYPTPAYS_CALLBACK_HOSTNAME` exactly matches the registered public hostname and contains no scheme, port, path, or trailing dot.
- The proxy preserves the original HTTP method, raw body, path, query ordering, and percent encoding.
- Exactly one `X-CryptPay-Timestamp` and one `X-CryptPay-Signature` header reach Laravel.
- Application and worker clocks are synchronized.
- The configured callback transport matches payment creation.
- The public-key endpoint and selected Laravel cache store are available.

The default provider permits only one cooldown-bounded key refresh. Repeated invalid callbacks cannot cause unlimited public-key retrieval.

## Callback returns HTTP 400

The signature passed, but the authenticated payload was invalid for the selected transport. Common causes are a JSON/form/GET mismatch, duplicate parameters, conflicting query and body fields, malformed encoding, invalid decimal strings, or inconsistent `result` and `pending` lifecycle fields.

## Callback returns HTTP 419

Browser CSRF middleware is intercepting the route before CryptPays verification. Prefer `routes/api.php`. If the route must be in the web group, exclude only the exact callback path in `bootstrap/app.php`:

```php
use Illuminate\Foundation\Configuration\Middleware;

->withMiddleware(function (Middleware $middleware): void {
    $middleware->validateCsrfTokens(except: [
        'cryptpays/callback',
    ]);
})
```

Never disable CSRF globally. CryptPays signature middleware remains mandatory on the excluded route.

## Gateway retries after application processing

CryptPays accepts exact HTTP 200 only. Return it after the application-owned database transaction commits. HTTP 201, 202, 204, redirects, uncaught exceptions, timeouts, and transaction failures are unsuccessful acknowledgements.

## Duplicate or out-of-order callbacks

Pending and confirmed callbacks share one UUID. Use a unique `(uuid, lifecycle-stage)` receipt and a separate idempotency constraint for the confirmed business effect. A delayed pending event must not downgrade a confirmed payment. A transaction failure must roll back both the receipt and business change so a retry can proceed.

## Configuration cache failure

Publish configuration, use scalar configuration values, then run:

```bash
php artisan config:clear
php artisan config:cache
```

Do not call `env()` from application code. Access published settings through `config('cryptpays...')`.

## Payment creation transport failure

The remote outcome may be uncertain. Payment creation is never automatically retried. Reconcile deliberately using the same exact ticker, callback URL, payout address, transport, pending flag, confirmations, priority, and conversion setting; do not change identity to force another address.

## Package installation before the Laravel release

The core `cryptpays/sdk-php:^0.1.0` dependency is published through Packagist. This Laravel package must not be advertised as installable from Packagist until its owner-approved release is registered. Its distributable metadata contains no absolute path or private repository reference.
