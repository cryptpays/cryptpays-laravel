<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Tests\Feature;

use CryptPays\Enum\CallbackLifecycle;
use CryptPays\Enum\CallbackTransport;
use CryptPays\Exception\HttpException as CryptPaysHttpException;
use CryptPays\Laravel\Callback\CallbackVerifierFactory;
use CryptPays\Laravel\Callback\VerifiedCallbackContext;
use CryptPays\Laravel\Http\Middleware\VerifyCryptPaysCallback;
use CryptPays\Laravel\Tests\Fixtures\ConformanceFixture;
use CryptPays\Laravel\Tests\Fixtures\GoldenCallbackVector;
use CryptPays\Laravel\Tests\Support\MockHttpClient;
use CryptPays\Laravel\Tests\TestCase;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CallbackTransportConformanceTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $fixture;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture = ConformanceFixture::load();
        $this->app['config']->set('cryptpays.callback.public_key', $this->publicKey());
        $this->setClock($this->timestamp());
    }

    public function test_all_signed_callback_transports_use_the_finalized_php_parser(): void
    {
        foreach ($this->vectors() as $vector) {
            $transport = CallbackTransport::from($this->string($vector, 'transport'));
            $request = $this->request($vector);

            $response = $this->app->make(VerifyCryptPaysCallback::class)->handle(
                $request,
                static fn (): Response => new Response('OK', Response::HTTP_OK),
                $transport->value,
            );
            $context = $this->app->make(VerifiedCallbackContext::class);
            $payload = $context->payload($request);

            self::assertSame(Response::HTTP_OK, $response->getStatusCode());
            self::assertSame($transport, $context->transport($request));
            self::assertSame($this->string($vector, 'expected_lifecycle'), $payload->lifecycle->name === 'Pending' ? 'pending' : 'confirmed');
            self::assertSame('123e4567-e89b-42d3-a456-426614174000', $payload->uuid);
            self::assertSame('order-001', $payload->additional['order_id'] ?? null);
            self::assertSame(
                $this->string($vector, 'canonical_sha256'),
                hash('sha256', $context->get($request)->canonicalRequest),
            );

            if ($payload->lifecycle === CallbackLifecycle::Confirmed) {
                self::assertSame('100.000000000000000001', (string) $payload->valueCoin);
                self::assertTrue($payload->isConfirmed());
            } else {
                self::assertSame('0.000000000000000001', (string) $payload->valueCoin);
                self::assertTrue($payload->isPending());
            }
        }
    }

    public function test_timestamp_boundaries_match_the_shared_fixture(): void
    {
        $vector = $this->vector('json-confirmed');
        $this->app['config']->set('cryptpays.callback.transport', CallbackTransport::JsonPost->value);

        foreach ([-300, 0, 300] as $offset) {
            $this->setClock($this->timestamp() + $offset);
            $response = $this->app->make(VerifyCryptPaysCallback::class)->handle(
                $this->request($vector),
                static fn (): Response => new Response('OK'),
            );

            self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        }

        foreach ([-301, 301] as $offset) {
            $this->setClock($this->timestamp() + $offset);

            try {
                $this->app->make(VerifyCryptPaysCallback::class)->handle(
                    $this->request($vector),
                    static fn (): Response => new Response('OK'),
                );
                self::fail('Expected an expired callback to be rejected.');
            } catch (HttpException $exception) {
                self::assertSame(Response::HTTP_UNAUTHORIZED, $exception->getStatusCode());
            }
        }
    }

    public function test_invalid_signatures_are_rejected_without_exposing_payloads(): void
    {
        $vector = $this->vector('json-confirmed');
        $invalidInputs = $this->fixture['callbacks']['invalid_signature_inputs'] ?? null;
        self::assertIsArray($invalidInputs);

        foreach ($invalidInputs as $signature) {
            self::assertIsString($signature);
            $request = $this->request($vector, $signature);

            try {
                $this->app->make(VerifyCryptPaysCallback::class)->handle(
                    $request,
                    static fn (): Response => new Response('OK'),
                );
                self::fail('Expected an invalid callback signature to be rejected.');
            } catch (HttpException $exception) {
                self::assertSame(Response::HTTP_UNAUTHORIZED, $exception->getStatusCode());
                self::assertSame('Invalid CryptPays callback.', $exception->getMessage());
            }

            try {
                $this->app->make(VerifiedCallbackContext::class)->payload($request);
                self::fail('An unverified callback payload must not be exposed.');
            } catch (LogicException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_authenticated_payload_is_rejected_when_configured_transport_conflicts(): void
    {
        $this->app['config']->set('cryptpays.callback.transport', CallbackTransport::FormPost->value);

        try {
            $this->app->make(VerifyCryptPaysCallback::class)->handle(
                $this->request($this->vector('json-confirmed')),
                static fn (): Response => new Response('OK'),
            );
            self::fail('Expected a transport mismatch to be rejected.');
        } catch (HttpException $exception) {
            self::assertSame(Response::HTTP_BAD_REQUEST, $exception->getStatusCode());
            self::assertSame('Invalid CryptPays callback payload.', $exception->getMessage());
        }
    }

    public function test_one_bounded_key_refresh_accepts_a_rotated_public_key(): void
    {
        $transport = new MockHttpClient([
            new PsrResponse(200, ['Content-Type' => 'text/plain'], GoldenCallbackVector::PUBLIC_KEY),
            new PsrResponse(200, ['Content-Type' => 'text/plain'], $this->publicKey()),
        ]);
        $this->app->instance('cryptpays.test.transport', $transport);
        $this->app['config']->set('cryptpays.http.client', 'cryptpays.test.transport');
        $this->app['config']->set('cryptpays.callback.public_key', null);
        $this->app['config']->set('cryptpays.callback.transport', CallbackTransport::JsonPost->value);

        $vector = $this->vector('json-confirmed');
        $response = $this->app->make(VerifyCryptPaysCallback::class)->handle(
            $this->request($vector),
            static fn (): Response => new Response('OK'),
        );

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertCount(2, $transport->requests);

        $tamperedSignature = 'A'.substr($this->string($vector, 'signature'), 1);
        try {
            $this->app->make(VerifyCryptPaysCallback::class)->handle(
                $this->request($vector, $tamperedSignature),
                static fn (): Response => new Response('OK'),
            );
            self::fail('Expected a tampered callback signature to be rejected.');
        } catch (HttpException $exception) {
            self::assertSame(Response::HTTP_UNAUTHORIZED, $exception->getStatusCode());
        }

        self::assertCount(2, $transport->requests, 'The refresh cooldown must prevent repeated key retrieval.');
    }

    public function test_repeated_expired_callbacks_cannot_trigger_unrestricted_key_retrieval(): void
    {
        $transport = new MockHttpClient([
            new PsrResponse(200, ['Content-Type' => 'text/plain'], $this->publicKey()),
            new PsrResponse(200, ['Content-Type' => 'text/plain'], $this->publicKey()),
        ]);
        $this->app->instance('cryptpays.test.transport', $transport);
        $this->app['config']->set('cryptpays.http.client', 'cryptpays.test.transport');
        $this->app['config']->set('cryptpays.callback.public_key', null);
        $this->app['config']->set('cryptpays.callback.transport', CallbackTransport::JsonPost->value);
        $this->setClock($this->timestamp() + 301);
        $vector = $this->vector('json-confirmed');

        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $this->app->make(VerifyCryptPaysCallback::class)->handle(
                    $this->request($vector),
                    static fn (): Response => new Response('OK'),
                );
                self::fail('Expected an expired callback to be rejected.');
            } catch (HttpException $exception) {
                self::assertSame(Response::HTTP_UNAUTHORIZED, $exception->getStatusCode());
            }
        }

        self::assertCount(2, $transport->requests);
    }

    public function test_public_key_refresh_failure_remains_retryable(): void
    {
        $transport = new MockHttpClient([
            new PsrResponse(200, ['Content-Type' => 'text/plain'], GoldenCallbackVector::PUBLIC_KEY),
            new PsrResponse(503),
        ]);
        $this->app->instance('cryptpays.test.transport', $transport);
        $this->app['config']->set('cryptpays.http.client', 'cryptpays.test.transport');
        $this->app['config']->set('cryptpays.callback.public_key', null);
        $this->app['config']->set('cryptpays.callback.transport', CallbackTransport::JsonPost->value);

        try {
            $this->app->make(VerifyCryptPaysCallback::class)->handle(
                $this->request($this->vector('json-confirmed')),
                static fn (): Response => new Response('OK'),
            );
            self::fail('Expected public-key refresh failure to propagate.');
        } catch (CryptPaysHttpException $exception) {
            self::assertSame(503, $exception->statusCode);
        }

        self::assertCount(2, $transport->requests);

        try {
            $this->app->make(VerifyCryptPaysCallback::class)->handle(
                $this->request($this->vector('json-confirmed')),
                static fn (): Response => new Response('OK'),
            );
            self::fail('Expected the invalid callback to remain rejected.');
        } catch (HttpException $exception) {
            self::assertSame(Response::HTTP_UNAUTHORIZED, $exception->getStatusCode());
        }

        self::assertCount(
            2,
            $transport->requests,
            'The shared refresh cooldown must prevent repeated retrieval after a refresh failure.',
        );
    }

    /** @return list<array<string, mixed>> */
    private function vectors(): array
    {
        $vectors = $this->fixture['callbacks']['vectors'] ?? null;
        self::assertIsArray($vectors);

        return array_values($vectors);
    }

    /** @return array<string, mixed> */
    private function vector(string $id): array
    {
        foreach ($this->vectors() as $vector) {
            if (($vector['id'] ?? null) === $id) {
                return $vector;
            }
        }

        self::fail(sprintf('Missing callback fixture vector %s.', $id));
    }

    /** @param array<string, mixed> $vector */
    private function request(array $vector, ?string $signature = null): Request
    {
        $target = $this->string($vector, 'request_target');
        $rawBody = base64_decode($this->string($vector, 'raw_body_base64'), true);
        self::assertIsString($rawBody);

        return Request::create(
            'https://untrusted.example'.$target,
            $this->string($vector, 'method'),
            server: [
                'HTTP_X_CRYPTPAY_TIMESTAMP' => (string) $this->timestamp(),
                'HTTP_X_CRYPTPAY_SIGNATURE' => $signature ?? $this->string($vector, 'signature'),
                'REQUEST_URI' => $target,
            ],
            content: $rawBody,
        );
    }

    private function setClock(int $timestamp): void
    {
        $this->app->instance(
            CallbackVerifierFactory::class,
            new CallbackVerifierFactory(300, static fn (): int => $timestamp),
        );
    }

    private function timestamp(): int
    {
        $timestamp = $this->fixture['callbacks']['timestamp'] ?? null;
        self::assertIsString($timestamp);

        return (int) $timestamp;
    }

    private function publicKey(): string
    {
        $publicKey = $this->fixture['callbacks']['public_key_pem'] ?? null;
        self::assertIsString($publicKey);

        return $publicKey;
    }

    /** @param array<string, mixed> $data */
    private function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        self::assertIsString($value);

        return $value;
    }
}
