<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Tests\Feature;

use CryptPays\CryptPaysClient;
use CryptPays\Exception\ApiException;
use CryptPays\Exception\MalformedResponseException;
use CryptPays\Laravel\Tests\Fixtures\ConformanceFixture;
use CryptPays\Laravel\Tests\Support\MockHttpClient;
use CryptPays\Laravel\Tests\TestCase;
use CryptPays\Request\CreatePaymentRequest;
use GuzzleHttp\Psr7\Response;

final class PhpSdkContractConformanceTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $fixture;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture = ConformanceFixture::load();
    }

    public function test_catalog_and_currency_information_preserve_nullable_minimums(): void
    {
        $api = $this->apiFixture();
        $transport = $this->bindTransport([
            $this->jsonResponse($this->array($api, 'catalog_response')),
            $this->jsonResponse($this->array($api, 'currency_info_nullable_minimum')),
        ]);
        $client = $this->app->make(CryptPaysClient::class);

        $currency = $client->listCurrencies()->get('bep20_usdt');
        $information = $client->getCurrencyInfo('bep20_usdt');

        self::assertNotNull($currency);
        self::assertNull($currency->minimum);
        self::assertSame('preserved', $currency->additional['additive_catalog_field'] ?? null);
        self::assertNull($information->minimumTransaction);
        self::assertSame('1.00', (string) $information->feePercent);
        self::assertSame('preserved', $information->additional['additive_info_field'] ?? null);
        self::assertCount(2, $transport->requests);
    }

    public function test_payment_creation_preserves_identity_decimal_and_additive_fields(): void
    {
        $api = $this->apiFixture();
        $transport = $this->bindTransport([
            $this->jsonResponse($this->array($api, 'payment_creation_response')),
            $this->jsonResponse($this->array($api, 'payment_reuse_response')),
        ]);
        $request = new CreatePaymentRequest(
            'bep20_usdt',
            'https://merchant.example/callback?order_id=opaque-001',
            'merchant-address',
        );
        $client = $this->app->make(CryptPaysClient::class);

        $created = $client->createPayment($request);
        $reused = $client->createPayment($request);

        self::assertSame('deposit-address', $created->addressIn);
        self::assertNull($created->minimumTransactionCoin);
        self::assertSame('preserved', $created->additional['additive_payment_field'] ?? null);
        self::assertSame($created->addressIn, $reused->addressIn);
        self::assertCount(2, $transport->requests);
    }

    public function test_structured_api_errors_remain_typed_and_sanitized(): void
    {
        $error = $this->array($this->apiFixture(), 'structured_error');
        $status = $error['http_status'] ?? null;
        self::assertIsInt($status);
        $this->bindTransport([$this->jsonResponse($this->array($error, 'body'), $status)]);

        try {
            $this->app->make(CryptPaysClient::class)->getCurrencyInfo('invalid_ticker');
            self::fail('Expected a structured API error.');
        } catch (ApiException $exception) {
            self::assertSame(422, $exception->statusCode);
            self::assertSame(1001, $exception->apiCode);
            self::assertSame('VALIDATION_ERROR', $exception->error);
            self::assertSame('Synthetic validation failure.', $exception->apiMessage);
            self::assertSame('CryptPays API request failed with API code 1001.', $exception->getMessage());
        }
    }

    public function test_payment_identity_mismatch_is_rejected_by_the_php_sdk(): void
    {
        $response = $this->array($this->apiFixture(), 'payment_creation_response');
        $response['address_out'] = 'different-merchant-address';
        $this->bindTransport([$this->jsonResponse($response)]);

        $this->expectException(MalformedResponseException::class);

        $this->app->make(CryptPaysClient::class)->createPayment(new CreatePaymentRequest(
            'bep20_usdt',
            'https://merchant.example/callback?order_id=opaque-001',
            'merchant-address',
        ));
    }

    /** @param list<Response> $responses */
    private function bindTransport(array $responses): MockHttpClient
    {
        $transport = new MockHttpClient($responses);
        $this->app->instance('cryptpays.test.transport', $transport);
        $this->app['config']->set('cryptpays.http.client', 'cryptpays.test.transport');

        return $transport;
    }

    /** @return array<string, mixed> */
    private function apiFixture(): array
    {
        return $this->array($this->fixture, 'api');
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function array(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        self::assertIsArray($value);

        return $value;
    }

    /** @param array<string, mixed> $payload */
    private function jsonResponse(array $payload, int $status = 200): Response
    {
        return new Response(
            $status,
            ['Content-Type' => 'application/json'],
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }
}
