# Laravel quick start

Install the released Laravel package and its `cryptpays/sdk-php:^0.1.0` dependency from Packagist. The maintained public guide is available in the [official Laravel SDK documentation](https://docs.cryptpays.com/sdk-laravel.html).

## 1. Install and publish configuration

```bash
composer require cryptpays/laravel:^0.1
php artisan vendor:publish --tag=cryptpays-config
```

Laravel discovers the service provider and optional facade automatically. The Merchant API is keyless.

## 2. Configure the trusted callback hostname

```dotenv
CRYPTPAYS_CALLBACK_HOSTNAME=merchant.example
```

This must be the externally registered hostname only. Never derive it from `Host`, `Forwarded`, or `X-Forwarded-Host`. JSON POST is the default and recommended callback transport, so no transport setting is required for this workflow.

## 3. Create a payment address

```php
<?php

namespace App\Http\Controllers;

use CryptPays\CryptPaysClient;
use CryptPays\Enum\CallbackTransport;
use CryptPays\Request\CreatePaymentRequest;
use Illuminate\Http\JsonResponse;

final class CryptPaysCheckoutController
{
    public function __invoke(CryptPaysClient $cryptPays): JsonResponse
    {
        $currency = $cryptPays->listCurrencies()->get('bep20_usdt');

        abort_if($currency === null, 503, 'Selected payment currency is unavailable.');

        $payment = $cryptPays->createPayment(new CreatePaymentRequest(
            ticker: $currency->ticker,
            callbackUrl: 'https://merchant.example/api/cryptpays/callback?order_reference=opaque-random-reference',
            addressOut: '0x1111111111111111111111111111111111111111',
            notifyPending: true,
            callbackTransport: CallbackTransport::JsonPost,
        ));

        return response()->json([
            'ticker' => $currency->ticker,
            'network' => $currency->networkName,
            'address' => $payment->addressIn,
            'minimum' => $payment->minimumTransactionCoin?->__toString(),
        ]);
    }
}
```

The address and reference are synthetic. Select from the live currency catalog, keep monetary values as decimal strings, and display both the selected network and deposit address. Payment creation is never automatically retried.

## 4. Register the verified callback route

Place the callback route in `routes/api.php`, which avoids browser-session CSRF middleware while keeping the scope narrow:

```php
use App\Http\Controllers\CryptPaysCallbackController;
use Illuminate\Support\Facades\Route;

Route::post('/cryptpays/callback', CryptPaysCallbackController::class)
    ->middleware('cryptpays.callback:json_post')
    ->name('cryptpays.callback');
```

The middleware verifies the exact raw body, request target, configured hostname, timestamp, and RSA-SHA256 signature before it exposes typed payment data.

## 5. Persist idempotently and acknowledge

```php
use CryptPays\Laravel\Callback\VerifiedCallbackContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

public function __invoke(Request $request, VerifiedCallbackContext $callbacks)
{
    $payload = $callbacks->payload($request);

    DB::transaction(function () use ($payload): void {
        // Application code must lock its payment row, validate stored identity,
        // store a unique (uuid, lifecycle-stage) receipt, and apply the confirmed
        // business effect once. Pending and confirmed share the same UUID.
    });

    return response('OK', Response::HTTP_OK);
}
```

Return exact HTTP 200 only after the transaction commits. A signed callback is evidence of gateway delivery, not permission for automatic fulfilment without application-owned validation.

See the complete application-owned lifecycle example and all supported callback transports in the callback verification guide.
