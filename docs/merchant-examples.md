# Merchant integration examples

All addresses, callback URLs, volumes, and references below are synthetic. The Laravel package delegates API calls, decimal handling, responses, exceptions, and callback cryptography to `cryptpays/sdk-php`.

## Dependency injection

Inject `CryptPaysClient` directly into controllers, jobs, commands, or services:

```php
use CryptPays\CryptPaysClient;
use CryptPays\Enum\CallbackTransport;
use CryptPays\Request\CreatePaymentRequest;

public function store(CryptPaysClient $cryptPays)
{
    $catalog = $cryptPays->listCurrencies();
    $currency = $catalog->get('bep20_usdt');

    abort_if($currency === null, 503, 'Selected currency is unavailable.');

    $payment = $cryptPays->createPayment(new CreatePaymentRequest(
        ticker: $currency->ticker,
        callbackUrl: 'https://merchant.example/api/cryptpays/callback?order_reference=opaque-001',
        addressOut: '0x1111111111111111111111111111111111111111',
        notifyPending: true,
        callbackTransport: CallbackTransport::JsonPost,
    ));

    return view('checkout.cryptpays', compact('currency', 'payment'));
}
```

Do not hardcode a currency as enabled merely because it appears in an example. Select it from `listCurrencies()` at runtime.

## Facade

The facade returns the same PHP SDK types and exceptions:

```php
use CryptPays\Enum\CallbackTransport;
use CryptPays\Laravel\Facades\CryptPays;
use CryptPays\Request\CreatePaymentRequest;

$payment = CryptPays::createPayment(new CreatePaymentRequest(
    ticker: 'bep20_usdt',
    callbackUrl: 'https://merchant.example/api/cryptpays/callback?order_reference=opaque-002',
    addressOut: '0x1111111111111111111111111111111111111111',
    callbackTransport: CallbackTransport::JsonPost,
));
```

Dependency injection is preferable for most application services because dependencies remain explicit and easy to replace in tests.

## Display the payment address

```blade
<p>
    Send on network:
    <strong>{{ $currency->networkName }}</strong>
</p>
<p>
    Address:
    <code>{{ $payment->addressIn }}</code>
</p>

@if ($payment->minimumTransactionCoin !== null)
    <p>Current minimum: {{ (string) $payment->minimumTransactionCoin }}</p>
@endif
```

Always display and validate the selected network separately. A payment address alone does not identify a blockchain network.

## Optional local QR rendering

QR rendering is an application concern and is not a Laravel SDK dependency. If approved for the merchant application:

```bash
composer require chillerlan/php-qrcode:^6.0
```

```php
use chillerlan\QRCode\QRCode;
use RuntimeException;

$address = $payment->addressIn;
$qrDataUri = (new QRCode)->render($address);

if (! is_string($qrDataUri)
    || ! str_starts_with($qrDataUri, 'data:image/svg+xml;base64,')) {
    throw new RuntimeException('The local QR renderer returned an unexpected output type.');
}

return view('checkout.cryptpays', compact('currency', 'payment', 'qrDataUri'));
```

```blade
<img src="{{ $qrDataUri }}" alt="Payment address QR code">
<p>Network: <strong>{{ $currency->networkName }}</strong></p>
<p>Address: <code>{{ $payment->addressIn }}</code></p>
```

The QR payload is exactly the deposit address. Do not add an unverified URI prefix, amount, label, or metadata, and never send the address to an external QR service. Confirm that scanning reproduces the address byte-for-byte.

## Callback routes

Register only the transport selected during payment creation. JSON POST is recommended:

```php
Route::post('/cryptpays/callback', CryptPaysCallbackController::class)
    ->middleware('cryptpays.callback:json_post');
```

Form POST:

```php
Route::post('/cryptpays/form-callback', CryptPaysCallbackController::class)
    ->middleware('cryptpays.callback:form_post');
```

GET:

```php
Route::get('/cryptpays/get-callback', CryptPaysCallbackController::class)
    ->middleware('cryptpays.callback:get');
```

The same controller consumes the already verified typed payload:

```php
$payload = $callbacks->payload($request);

if ($payload->isPending()) {
    // Store informational pending state without downgrading confirmed state.
}

if ($payload->isConfirmed()) {
    // Inside one application transaction, validate and apply the effect once.
}
```

Pending and confirmed intentionally share one UUID. The complete controller under `examples/` illustrates application-owned receipts, row locking, duplicate comparison, rollback behavior, and exact HTTP 200 acknowledgement. The models and schema are intentionally not provided by the package.

## Pricing-tier selection

```php
$schedule = $cryptPays->getPricing();
$tier = $schedule->tierForVolume('12500.000000000000000001');

if ($tier !== null) {
    $advertisedFeePercent = (string) $tier->feePercent;
}
```

Selection uses exact decimal comparison. It does not calculate authoritative merchant volume, guarantee the callback fee, estimate network cost, or predict settlement.

## Payment logs

```php
$callbackUrl = 'https://merchant.example/api/cryptpays/callback?order_reference=opaque-001';
$logs = $cryptPays->getPaymentLogs('bep20_usdt', $callbackUrl);

foreach ($logs->callbacks as $delivery) {
    // Reconcile server-side against application-owned payment records.
}
```

The complete callback URL is capability-sensitive. Keep payment-log retrieval server-side and redact callback URLs from responses, logs, analytics, and exception telemetry.

## API and transport exceptions

```php
use CryptPays\Exception\ApiException;
use CryptPays\Exception\HttpException;
use CryptPays\Exception\MalformedResponseException;
use CryptPays\Exception\TransportException;

try {
    $payment = $cryptPays->createPayment($request);
} catch (ApiException $exception) {
    $code = $exception->apiCode;
    $validationErrors = $exception->validationErrors;
} catch (TransportException $exception) {
    // Creation may have succeeded remotely. Never retry automatically or with
    // changed identity; reconcile deliberately using the same exact request.
} catch (HttpException $exception) {
    $retryAfter = $exception->retryAfterSeconds;
} catch (MalformedResponseException $exception) {
    // The response failed the finalized typed contract or identity checks.
}
```

Do not include callback URLs, signed payloads, addresses, or transaction identifiers in user-facing errors or routine logs.
