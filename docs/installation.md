# Laravel installation and configuration

## Installation after release

```bash
composer require cryptpays/laravel:^0.1
php artisan vendor:publish --tag=cryptpays-config
```

Package discovery registers the service provider and `CryptPays` facade. Manual registration is only needed when package discovery is disabled.

The package requires the published `cryptpays/sdk-php:^0.1.0` dependency directly from Packagist. Its distributable `composer.json` contains no path, VCS, private, or local repository definitions.

## Supported combinations

- Laravel 12: PHP 8.2 or newer.
- Laravel 13: PHP 8.3 or newer.

The CI matrix resolves Laravel 12 on PHP 8.2, 8.3, and 8.4; Laravel 13 on PHP 8.3 and 8.4; and a Laravel 12/PHP 8.2 lowest-dependency job. Laravel 10 and 11 are not in the supported release matrix. CI does not disable or ignore Composer security advisories.

Compatibility and consumer-install checks resolve `cryptpays/sdk-php:^0.1.0` through Packagist.

## Callback transport

JSON POST is the recommended transport:

```dotenv
CRYPTPAYS_CALLBACK_HOSTNAME=merchant.example
CRYPTPAYS_CALLBACK_TRANSPORT=json_post
```

Supported configuration values are `json_post`, `form_post`, and `get`. A route may select its transport explicitly with `cryptpays.callback:json_post`, `cryptpays.callback:form_post`, or `cryptpays.callback:get`; the route parameter takes precedence over the configured default. The selected value must match the transport used when the payment address was created.

## HTTP transport

The default transport is Guzzle configured with the package timeouts, redirects disabled, and HTTP exceptions disabled. Configure it through environment values:

```dotenv
CRYPTPAYS_CONNECT_TIMEOUT=5
CRYPTPAYS_REQUEST_TIMEOUT=15
CRYPTPAYS_RETRY_SAFE_READS=false
```

`CRYPTPAYS_BASE_URI` is trusted deployment configuration, not tenant or request input. Leave the official HTTPS endpoint unchanged outside isolated testing; accepting a caller-controlled base URI would create an SSRF path.

For a custom PSR-18 transport, bind it in a service provider and reference its container service ID in `config/cryptpays.php`:

```php
use Psr\Http\Client\ClientInterface;

$this->app->singleton('merchant.cryptpays.http', function (): ClientInterface {
    return new YourPsr18Client(/* explicit timeout and redirect policy */);
});
```

```php
'http' => [
    'client' => 'merchant.cryptpays.http',
    'request_factory' => null,
    'stream_factory' => null,
],
```

The configured service must implement `Psr\Http\Client\ClientInterface`. Request and stream factory service IDs must implement the corresponding PSR-17 interfaces. PSR-18 does not standardize timeouts or redirects, so a custom transport must configure those itself.

## Public-key provider

By default, the package retrieves the public verification key through `CryptPaysClient::getCallbackPublicKey()` and caches only the public PEM value. Configure cache store, key, and explicit TTL in `config/cryptpays.php`.

The TTL must be between one second and 24 hours. Malformed cached material is evicted and retrieved again through the typed PHP SDK. Cache-lock-capable stores coalesce concurrent misses and refreshes. After a verification failure, the middleware performs at most one refresh per configured cooldown and re-runs the complete signature and timestamp verification; it never bypasses freshness checks. Retrieval failures remain non-200 so the gateway can retry.

For deployments that manage the public key out of band, set `CRYPTPAYS_CALLBACK_PUBLIC_KEY` to the PEM value. It is a public verification key, never a private key. Application code may replace the `CallbackPublicKeyProvider` binding for an alternative trusted key-distribution mechanism.

Custom providers implement both `get()` for normal lookup and `refresh()` for the middleware's single controlled rotation attempt. Neither method may return private-key material; the PHP SDK's `CallbackPublicKey` validation accepts RSA public keys only.
