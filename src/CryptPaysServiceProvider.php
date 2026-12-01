<?php

declare(strict_types=1);

namespace CryptPays\Laravel;

use CryptPays\Config\ClientConfig;
use CryptPays\Config\RetryPolicy;
use CryptPays\CryptPaysClient;
use CryptPays\Exception\ConfigurationException;
use CryptPays\Laravel\Callback\CachedCallbackPublicKeyProvider;
use CryptPays\Laravel\Callback\CallbackVerifierFactory;
use CryptPays\Laravel\Callback\VerifiedCallbackContext;
use CryptPays\Laravel\Contracts\CallbackPublicKeyProvider;
use CryptPays\Laravel\Http\Middleware\VerifyCryptPaysCallback;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

final class CryptPaysServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cryptpays.php', 'cryptpays');

        $this->app->singleton(ClientConfig::class, function (Container $app): ClientConfig {
            $config = $app->make(ConfigRepository::class);
            $retry = $this->bool($config->get('cryptpays.retry.safe_reads', false), 'retry.safe_reads')
                ? RetryPolicy::safeReads(
                    (int) $config->get('cryptpays.retry.max_attempts', 3),
                    (int) $config->get('cryptpays.retry.initial_delay_milliseconds', 100),
                    (int) $config->get('cryptpays.retry.maximum_delay_milliseconds', 1000),
                    $this->statusCodes($config->get('cryptpays.retry.status_codes', [429, 502, 503, 504])),
                )
                : RetryPolicy::none();

            return new ClientConfig(
                (string) $config->get('cryptpays.base_uri', ClientConfig::DEFAULT_BASE_URI),
                (float) $config->get('cryptpays.http.connect_timeout_seconds', 5),
                (float) $config->get('cryptpays.http.request_timeout_seconds', 15),
                (string) $config->get('cryptpays.http.user_agent', 'cryptpays-laravel/0.1.0'),
                $retry,
                $this->bool($config->get('cryptpays.http.allow_insecure_http', false), 'http.allow_insecure_http'),
            );
        });

        $this->app->singleton(CryptPaysClient::class, function (Container $app): CryptPaysClient {
            $config = $app->make(ConfigRepository::class);
            $clientConfig = $app->make(ClientConfig::class);

            $httpClient = $this->resolveConfiguredService(
                $app,
                $config->get('cryptpays.http.client'),
                ClientInterface::class,
                static fn (): ClientInterface => new Client([
                    'connect_timeout' => $clientConfig->connectTimeoutSeconds,
                    'timeout' => $clientConfig->requestTimeoutSeconds,
                    'allow_redirects' => false,
                    'http_errors' => false,
                ]),
            );

            $requestFactory = $this->resolveConfiguredService(
                $app,
                $config->get('cryptpays.http.request_factory'),
                RequestFactoryInterface::class,
                static fn (): RequestFactoryInterface => new HttpFactory,
            );

            $streamFactory = $this->resolveConfiguredService(
                $app,
                $config->get('cryptpays.http.stream_factory'),
                StreamFactoryInterface::class,
                static fn (): StreamFactoryInterface => new HttpFactory,
            );

            return new CryptPaysClient($httpClient, $requestFactory, $streamFactory, $clientConfig);
        });

        $this->app->singleton(CallbackPublicKeyProvider::class, function (Container $app): CallbackPublicKeyProvider {
            $config = $app->make(ConfigRepository::class);
            $store = $config->get('cryptpays.callback.public_key_cache.store');

            if ($store !== null && ! is_string($store)) {
                throw new ConfigurationException('callback.public_key_cache.store must be a string or null.');
            }

            return new CachedCallbackPublicKeyProvider(
                $app->make(CryptPaysClient::class),
                $app->make(CacheFactory::class)->store($store),
                $this->nullableString($config->get('cryptpays.callback.public_key')),
                $this->bool($config->get('cryptpays.callback.public_key_cache.enabled', true), 'callback.public_key_cache.enabled'),
                (string) $config->get('cryptpays.callback.public_key_cache.key', 'cryptpays:callback-public-key:v1'),
                (int) $config->get('cryptpays.callback.public_key_cache.ttl_seconds', 3600),
                (int) $config->get('cryptpays.callback.public_key_cache.refresh_cooldown_seconds', 60),
            );
        });

        $this->app->singleton(CallbackVerifierFactory::class, function (Container $app): CallbackVerifierFactory {
            $config = $app->make(ConfigRepository::class);

            return new CallbackVerifierFactory(
                (int) $config->get('cryptpays.callback.freshness_window_seconds', 300),
            );
        });

        $this->app->singleton(VerifiedCallbackContext::class);
    }

    public function boot(Router $router): void
    {
        $this->publishes([
            __DIR__.'/../config/cryptpays.php' => config_path('cryptpays.php'),
        ], 'cryptpays-config');

        $router->aliasMiddleware('cryptpays.callback', VerifyCryptPaysCallback::class);
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $expected
     * @param  callable(): T  $default
     * @return T
     */
    private function resolveConfiguredService(
        Container $app,
        mixed $serviceId,
        string $expected,
        callable $default,
    ): object {
        if ($serviceId === null || $serviceId === '') {
            return $default();
        }

        if (! is_string($serviceId)) {
            throw new ConfigurationException(sprintf('Configured %s service must be a container service ID.', $expected));
        }

        $service = $app->make($serviceId);
        if (! $service instanceof $expected) {
            throw new ConfigurationException(sprintf('Configured service must implement %s.', $expected));
        }

        return $service;
    }

    /** @return list<int> */
    private function statusCodes(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new ConfigurationException('retry.status_codes must be a list of HTTP status codes.');
        }

        $statusCodes = [];
        foreach ($value as $statusCode) {
            if (! is_int($statusCode)) {
                throw new ConfigurationException('retry.status_codes must contain only integers.');
            }

            $statusCodes[] = $statusCode;
        }

        return $statusCodes;
    }

    private function bool(mixed $value, string $key): bool
    {
        if (! is_bool($value)) {
            throw new ConfigurationException(sprintf('%s must be a boolean.', $key));
        }

        return $value;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw new ConfigurationException('callback.public_key must be a string or null.');
        }

        return $value;
    }
}
