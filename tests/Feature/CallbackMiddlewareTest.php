<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Tests\Feature;

use CryptPays\Exception\ConfigurationException;
use CryptPays\Laravel\Callback\CallbackVerifierFactory;
use CryptPays\Laravel\Callback\VerifiedCallbackContext;
use CryptPays\Laravel\Http\Middleware\VerifyCryptPaysCallback;
use CryptPays\Laravel\Tests\Fixtures\GoldenCallbackVector;
use CryptPays\Laravel\Tests\TestCase;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CallbackMiddlewareTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app['config']->set('cryptpays.callback.public_key', GoldenCallbackVector::PUBLIC_KEY);
        $this->app->instance(
            CallbackVerifierFactory::class,
            new CallbackVerifierFactory(
                300,
                static fn (): int => (int) GoldenCallbackVector::TIMESTAMP,
            ),
        );
    }

    public function test_middleware_verifies_backend_golden_vector_before_exposing_typed_payload(): void
    {
        $request = $this->goldenRequest();
        $middleware = $this->app->make(VerifyCryptPaysCallback::class);

        $transactionCommitted = false;
        $response = $middleware->handle(
            $request,
            static function () use (&$transactionCommitted): Response {
                $transactionCommitted = true;

                return new Response('OK', Response::HTTP_OK);
            },
        );
        $context = $this->app->make(VerifiedCallbackContext::class);
        $payload = $context->payload($request);

        self::assertTrue($transactionCommitted);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(GoldenCallbackVector::BODY, $context->get($request)->request->rawBody);
        self::assertSame(GoldenCallbackVector::REQUEST_TARGET, $context->get($request)->request->requestTarget);
        self::assertSame('merchant.example', explode("\n", $context->get($request)->canonicalRequest)[3]);
        self::assertTrue($payload->isConfirmed());
        self::assertSame('100.00', (string) $payload->valueCoin);
    }

    public function test_request_host_is_not_trusted_for_signature_verification(): void
    {
        $request = $this->goldenRequest('attacker.invalid');

        $this->app->make(VerifyCryptPaysCallback::class)->handle(
            $request,
            static fn (): Response => new Response,
        );

        self::assertSame(
            'Merchant.Example',
            $this->app->make(VerifiedCallbackContext::class)->get($request)->request->host,
        );
    }

    public function test_one_changed_raw_body_byte_is_rejected_and_not_exposed(): void
    {
        $request = $this->goldenRequest(content: GoldenCallbackVector::BODY."\n");

        try {
            $this->app->make(VerifyCryptPaysCallback::class)->handle(
                $request,
                static fn (): Response => new Response,
            );
            self::fail('Expected callback verification to fail.');
        } catch (HttpException $exception) {
            self::assertSame(401, $exception->getStatusCode());
            self::assertSame('Invalid CryptPays callback.', $exception->getMessage());
        }

        $this->expectException(\LogicException::class);
        $this->app->make(VerifiedCallbackContext::class)->get($request);
    }

    public function test_exact_request_target_is_required(): void
    {
        $request = $this->goldenRequest(target: '/payments/callback?order_id=abc+123');

        $this->expectException(HttpException::class);

        $this->app->make(VerifyCryptPaysCallback::class)->handle(
            $request,
            static fn (): Response => new Response,
        );
    }

    public function test_timestamp_outside_backend_window_is_rejected(): void
    {
        $this->app->instance(
            CallbackVerifierFactory::class,
            new CallbackVerifierFactory(
                300,
                static fn (): int => (int) GoldenCallbackVector::TIMESTAMP + 301,
            ),
        );

        $this->expectException(HttpException::class);

        $this->app->make(VerifyCryptPaysCallback::class)->handle(
            $this->goldenRequest(),
            static fn (): Response => new Response,
        );
    }

    public function test_ambiguous_signature_header_is_rejected(): void
    {
        $request = $this->goldenRequest();
        $request->headers->set('X-CryptPay-Signature', [
            GoldenCallbackVector::SIGNATURE,
            GoldenCallbackVector::SIGNATURE,
        ]);

        $this->expectException(HttpException::class);

        $this->app->make(VerifyCryptPaysCallback::class)->handle(
            $request,
            static fn (): Response => new Response,
        );
    }

    public function test_unsupported_callback_transport_configuration_is_rejected(): void
    {
        $this->app['config']->set('cryptpays.callback.transport', 'unsupported');

        $this->expectException(ConfigurationException::class);

        $this->app->make(VerifyCryptPaysCallback::class)->handle(
            $this->goldenRequest(),
            static fn (): Response => new Response,
        );
    }

    public function test_missing_trusted_callback_hostname_is_rejected_as_configuration_error(): void
    {
        $this->app['config']->set('cryptpays.callback.hostname', null);

        $this->expectException(ConfigurationException::class);

        $this->app->make(VerifyCryptPaysCallback::class)->handle(
            $this->goldenRequest(),
            static fn (): Response => new Response,
        );
    }

    public function test_non_string_callback_transport_is_rejected(): void
    {
        $this->app['config']->set('cryptpays.callback.transport', ['json_post']);

        $this->expectException(ConfigurationException::class);

        $this->app->make(VerifyCryptPaysCallback::class)->handle(
            $this->goldenRequest(),
            static fn (): Response => new Response,
        );
    }

    public function test_invalid_refresh_configuration_is_rejected(): void
    {
        $this->app['config']->set('cryptpays.callback.refresh_public_key_on_verification_failure', 'yes');

        $this->expectException(ConfigurationException::class);

        $this->app->make(VerifyCryptPaysCallback::class)->handle(
            $this->goldenRequest(content: GoldenCallbackVector::BODY."\n"),
            static fn (): Response => new Response,
        );
    }

    public function test_key_refresh_can_be_explicitly_disabled(): void
    {
        $this->app['config']->set('cryptpays.callback.refresh_public_key_on_verification_failure', false);

        try {
            $this->app->make(VerifyCryptPaysCallback::class)->handle(
                $this->goldenRequest(content: GoldenCallbackVector::BODY."\n"),
                static fn (): Response => new Response,
            );
            self::fail('Expected the tampered callback to fail.');
        } catch (HttpException $exception) {
            self::assertSame(Response::HTTP_UNAUTHORIZED, $exception->getStatusCode());
        }
    }

    private function goldenRequest(
        string $host = 'untrusted.example',
        string $target = GoldenCallbackVector::REQUEST_TARGET,
        string $content = GoldenCallbackVector::BODY,
    ): Request {
        return Request::create(
            'https://'.$host.$target,
            'POST',
            server: [
                'HTTP_X_CRYPTPAY_TIMESTAMP' => GoldenCallbackVector::TIMESTAMP,
                'HTTP_X_CRYPTPAY_SIGNATURE' => GoldenCallbackVector::SIGNATURE,
                'REQUEST_URI' => $target,
            ],
            content: $content,
        );
    }
}
