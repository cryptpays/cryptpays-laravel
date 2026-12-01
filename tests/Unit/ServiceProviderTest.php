<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Tests\Unit;

use CryptPays\Config\ClientConfig;
use CryptPays\CryptPaysClient;
use CryptPays\Exception\ConfigurationException;
use CryptPays\Exception\HttpException;
use CryptPays\Laravel\Callback\CallbackVerifierFactory;
use CryptPays\Laravel\Contracts\CallbackPublicKeyProvider;
use CryptPays\Laravel\Facades\CryptPays;
use CryptPays\Laravel\Http\Middleware\VerifyCryptPaysCallback;
use CryptPays\Laravel\Tests\Support\MockHttpClient;
use CryptPays\Laravel\Tests\TestCase;
use CryptPays\Request\CreatePaymentRequest;
use GuzzleHttp\Psr7\Response;
use Illuminate\Routing\Router;
use stdClass;

final class ServiceProviderTest extends TestCase
{
    public function test_provider_registers_singleton_client_facade_and_middleware_alias(): void
    {
        $client = $this->app->make(CryptPaysClient::class);

        self::assertSame($client, $this->app->make(CryptPaysClient::class));
        self::assertSame($client, CryptPays::getFacadeRoot());
        self::assertSame(
            VerifyCryptPaysCallback::class,
            $this->app->make(Router::class)->getMiddleware()['cryptpays.callback'],
        );
    }

    public function test_configuration_builds_explicit_timeouts(): void
    {
        $this->app['config']->set('cryptpays.http.connect_timeout_seconds', 2.5);
        $this->app['config']->set('cryptpays.http.request_timeout_seconds', 8.0);

        $config = $this->app->make(ClientConfig::class);

        self::assertSame(2.5, $config->connectTimeoutSeconds);
        self::assertSame(8.0, $config->requestTimeoutSeconds);
    }

    public function test_injected_psr18_transport_is_used_by_the_sdk(): void
    {
        $transport = new MockHttpClient([
            $this->jsonResponse([
                'bep20_usdt' => [
                    'name' => 'Tether USD (BEP-20)',
                    'ticker' => 'bep20_usdt',
                    'minimum' => '1.250000000000000000',
                    'decimals' => 18,
                    'type' => 'token',
                    'asset_name' => 'Tether USD',
                    'symbol' => 'USDT',
                    'network_key' => 'bsc',
                    'network_name' => 'BNB Smart Chain',
                    'network_standard' => 'BEP-20',
                    'network_family' => 'evm',
                    'is_mainnet' => true,
                    'confirmations_required' => 12,
                ],
            ]),
        ]);
        $this->app->instance('cryptpays.test.transport', $transport);
        $this->app['config']->set('cryptpays.http.client', 'cryptpays.test.transport');

        $catalog = $this->app->make(CryptPaysClient::class)->listCurrencies();

        self::assertSame('1.250000000000000000', (string) $catalog->get('bep20_usdt')?->minimum);
        self::assertSame('/api/cryptocurrencies', $transport->requests[0]->getUri()->getPath());
    }

    public function test_safe_read_retries_never_apply_to_payment_creation(): void
    {
        $transport = new MockHttpClient([
            new Response(503),
            $this->jsonResponse([
                'address_in' => '0x2222222222222222222222222222222222222222',
                'address_out' => '0x1111111111111111111111111111111111111111',
                'callback_url' => 'https://merchant.example/callback?order=opaque',
                'priority' => 'default',
                'minimum_transaction_coin' => '1.00',
                'status' => 'success',
            ]),
        ]);
        $this->app->instance('cryptpays.test.transport', $transport);
        $this->app['config']->set('cryptpays.http.client', 'cryptpays.test.transport');
        $this->app['config']->set('cryptpays.retry.safe_reads', true);

        try {
            $this->app->make(CryptPaysClient::class)->createPayment(new CreatePaymentRequest(
                'bep20_usdt',
                'https://merchant.example/callback?order=opaque',
                '0x1111111111111111111111111111111111111111',
            ));
            self::fail('Expected payment creation to fail.');
        } catch (HttpException $exception) {
            self::assertSame(503, $exception->statusCode);
        }

        self::assertCount(1, $transport->requests);
    }

    public function test_package_configuration_can_be_cached(): void
    {
        try {
            $this->artisan('config:cache')->assertExitCode(0);
            self::assertFileExists($this->app->getCachedConfigPath());
        } finally {
            $this->artisan('config:clear')->assertExitCode(0);
        }
    }

    public function test_default_callback_verifier_factory_is_resolvable(): void
    {
        self::assertInstanceOf(
            CallbackVerifierFactory::class,
            $this->app->make(CallbackVerifierFactory::class),
        );
    }

    public function test_invalid_callback_cache_store_configuration_is_rejected(): void
    {
        $this->app['config']->set('cryptpays.callback.public_key_cache.store', ['array']);

        $this->expectException(ConfigurationException::class);

        $this->app->make(CallbackPublicKeyProvider::class);
    }

    public function test_invalid_custom_transport_service_id_is_rejected(): void
    {
        $this->app['config']->set('cryptpays.http.client', ['service']);

        $this->expectException(ConfigurationException::class);

        $this->app->make(CryptPaysClient::class);
    }

    public function test_custom_transport_must_implement_psr18(): void
    {
        $this->app->instance('cryptpays.invalid.transport', new stdClass);
        $this->app['config']->set('cryptpays.http.client', 'cryptpays.invalid.transport');

        $this->expectException(ConfigurationException::class);

        $this->app->make(CryptPaysClient::class);
    }

    public function test_retry_status_codes_must_be_a_list(): void
    {
        $this->app['config']->set('cryptpays.retry.safe_reads', true);
        $this->app['config']->set('cryptpays.retry.status_codes', ['temporary' => 503]);

        $this->expectException(ConfigurationException::class);

        $this->app->make(ClientConfig::class);
    }

    public function test_retry_status_codes_must_contain_integers(): void
    {
        $this->app['config']->set('cryptpays.retry.safe_reads', true);
        $this->app['config']->set('cryptpays.retry.status_codes', ['503']);

        $this->expectException(ConfigurationException::class);

        $this->app->make(ClientConfig::class);
    }

    public function test_retry_toggle_must_be_boolean(): void
    {
        $this->app['config']->set('cryptpays.retry.safe_reads', 'true');

        $this->expectException(ConfigurationException::class);

        $this->app->make(ClientConfig::class);
    }

    public function test_configured_public_key_must_be_string_or_null(): void
    {
        $this->app['config']->set('cryptpays.callback.public_key', ['invalid']);

        $this->expectException(ConfigurationException::class);

        $this->app->make(CallbackPublicKeyProvider::class);
    }

    /** @param array<string, mixed> $payload */
    private function jsonResponse(array $payload): Response
    {
        return new Response(
            200,
            ['Content-Type' => 'application/json'],
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }
}
