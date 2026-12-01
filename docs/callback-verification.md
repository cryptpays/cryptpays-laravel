# Callback verification

CryptPays signs callbacks with RSA-SHA256. The Laravel middleware delegates cryptographic verification and typed parsing to `cryptpays/sdk-php`.

## Route setup

```php
Route::post('/cryptpays/callback', CryptPaysCallbackController::class)
    ->middleware('cryptpays.callback:json_post');
```

Configure the exact externally registered hostname:

```dotenv
CRYPTPAYS_CALLBACK_HOSTNAME=merchant.example
CRYPTPAYS_CALLBACK_TRANSPORT=json_post
```

The value is a hostname only: no scheme, port, path, or trailing dot.

JSON POST is recommended. The finalized PHP SDK also authenticates and parses form POST and GET callbacks:

| Gateway transport | Route | Middleware |
| --- | --- | --- |
| JSON POST | `Route::post(...)` | `cryptpays.callback:json_post` |
| Form POST | `Route::post(...)` | `cryptpays.callback:form_post` |
| GET | `Route::get(...)` | `cryptpays.callback:get` |

The route argument is optional and overrides the configured default. Select transport from trusted route or configuration state, never from request input. The middleware verifies the signature before invoking the PHP SDK's typed parser. That parser rejects duplicate parameters, malformed encoding, conflicting query/body fields, invalid lifecycle combinations, and malformed decimal or required values. Authenticated callback URL query references remain available in `CallbackPayload::$additional`.

## Signed bytes

The verified canonical request is exactly:

```text
v1\n{timestamp}\n{UPPERCASE_METHOD}\n{lowercase_hostname}\n{exact_request_target}\n{raw_body}
```

The middleware:

1. reads the exact raw request content without JSON re-encoding;
2. uses the exact request target, including the original query string and encoding;
3. uses the configured external hostname rather than request headers;
4. requires exactly one `X-CryptPay-Timestamp` header and one strict Base64 `X-CryptPay-Signature` header;
5. enforces a freshness window no larger than 300 seconds;
6. verifies RSA-SHA256 through the PHP SDK;
7. parses only the authenticated raw body and request target through the PHP SDK; and
8. exposes `VerifiedCallback`, `CallbackTransport`, and the typed payload only after both steps succeed.

Any byte-level body or request-target change invalidates the signature. Do not trim whitespace, normalize percent encoding, reorder query parameters, or decode and re-encode JSON before verification.

Define this route in `routes/api.php` or an equivalently narrow middleware group that does not apply browser-session CSRF validation. Do not disable CSRF protection globally. Cryptographic callback verification is mandatory regardless of the chosen Laravel route group.

## Reverse proxies

Configure Laravel's trusted proxies separately and narrowly for your infrastructure, but do not use proxy-derived host headers as the signing hostname. A public client can often supply `Host`, `Forwarded`, or `X-Forwarded-Host`; the package intentionally ignores all of them for canonicalization.

Your proxy must preserve the raw request body and original request target. If it rewrites the path, query string, HTTP method, content encoding, or JSON body, verification must fail closed. Test the deployed proxy path before accepting live callbacks.

## Key caching and rotation

The verification key is public. The default provider caches its validated RSA public PEM with an explicit TTL of one hour, bounded to 24 hours. A malformed cache value is evicted and retrieved again; malformed remote or configured key material fails closed. Cache-lock-capable stores coordinate concurrent misses and refreshes.

One verification failure may trigger one public-key refresh per cooldown. The callback is then verified again from the beginning, including its timestamp. The cooldown prevents invalid-signature traffic from causing unbounded gateway requests. There is no key-ID or overlapping-key-window protocol.

To invalidate the cached value after an announced rotation:

```php
use CryptPays\Laravel\Contracts\CallbackPublicKeyProvider;

app(CallbackPublicKeyProvider::class)->forget();
```

Do not place a private key, mnemonic, wallet secret, or production credential in this configuration.

## Replay and transactional idempotency

The timestamp window limits replay opportunity but does not make callbacks idempotent. Pending and confirmed callbacks intentionally use the same UUID:

- `result="pending"`, `pending=1`: record an informational pending stage; never fulfil.
- `result="sent"`, `pending=0`: process the confirmed stage after business validation.

Treat the UUID and lifecycle stage as durable application data. A uniqueness constraint on UUID alone is incorrect because it can suppress confirmation after pending. Use an application-owned unique `(uuid, stage)` receipt key, or an equivalent transition-safe design, plus a separate unique idempotency key for the confirmed credit or fulfilment action.

The package intentionally ships no callback tables, migrations, order model, credit ledger, or automatic financial processing. The example controller shows the required transaction boundaries; adapt its application-owned model and column names to your schema.

Inside one database transaction:

1. find the order through an opaque, capability-safe callback identity;
2. lock the order or payment row;
3. classify the verified payload as `pending` or `confirmed`;
4. insert or compare the `(uuid, stage)` receipt under a database unique constraint;
5. validate ticker, payout address, expected business amount/policy, and allowed state transition;
6. record pending without downgrading an already confirmed payment;
7. for confirmed, perform the application-owned credit or fulfilment under its own unique idempotency key; and
8. commit before returning success.

The required outcomes are:

| Delivery sequence | Required application result |
| --- | --- |
| Pending first | Store pending; do not credit or fulfil. |
| Confirmed after pending | Advance the same UUID to confirmed and credit or fulfil exactly once. |
| Confirmed without pending | Confirm and credit or fulfil exactly once. |
| Duplicate pending | Compare with the stored pending receipt and make no business-state change. |
| Duplicate confirmed | Compare with the stored confirmed receipt and never credit or fulfil twice. |
| Delayed pending after confirmed | Optionally record the pending receipt, but never downgrade confirmed state. |
| Concurrent confirmed deliveries | Serialize on the application row and/or unique idempotency key; one action wins and the other becomes an equivalent duplicate. |
| Transaction failure followed by retry | Roll back receipt and business changes, return a failure, then process the gateway retry normally. |

On a duplicate stage, acknowledge only if the stored receipt is equivalent; reject conflicting content. The application owns underpayment, overpayment, expiry, refund, and fulfilment policies. The SDK does not invent them and does not automatically fulfil solely because a callback is signed.

Return exact HTTP 200 only after the durable transaction commits. Any other status—including 201, 202, 204, and redirects—is a delivery failure and may be retried. Let transaction failures escape to a non-200 response. Keep callback URLs, raw bodies, signatures, addresses, and transaction identifiers out of routine logs and exception telemetry.
