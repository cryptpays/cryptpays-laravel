<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Http\Middleware;

use Closure;
use CryptPays\Enum\CallbackTransport;
use CryptPays\Exception\CallbackPayloadException;
use CryptPays\Exception\CallbackVerificationException;
use CryptPays\Exception\ConfigurationException;
use CryptPays\Laravel\Callback\CallbackVerifierFactory;
use CryptPays\Laravel\Callback\VerifiedCallbackContext;
use CryptPays\Laravel\Contracts\CallbackPublicKeyProvider;
use CryptPays\Request\CallbackRequest;
use CryptPays\Webhook\VerifiedCallback;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class VerifyCryptPaysCallback
{
    public function __construct(
        private CallbackPublicKeyProvider $publicKeys,
        private CallbackVerifierFactory $verifiers,
        private VerifiedCallbackContext $context,
        private ConfigRepository $config,
    ) {}

    public function handle(Request $request, Closure $next, ?string $transport = null): mixed
    {
        try {
            $rawBody = $request->getContent();

            $hostname = $this->config->get('cryptpays.callback.hostname');
            if (! is_string($hostname) || $hostname === '') {
                throw new ConfigurationException('cryptpays.callback.hostname must be configured.');
            }

            $callbackRequest = new CallbackRequest(
                $request->getMethod(),
                $hostname,
                $request->getRequestUri(),
                $rawBody,
                $this->singleHeader($request, 'X-CryptPay-Timestamp'),
                $this->singleHeader($request, 'X-CryptPay-Signature'),
            );

            $verified = $this->verify($callbackRequest);
        } catch (CallbackVerificationException $exception) {
            throw new HttpException(
                Response::HTTP_UNAUTHORIZED,
                'Invalid CryptPays callback.',
                $exception,
            );
        }

        try {
            $callbackTransport = $this->transport($transport);
            $payload = $verified->payload($callbackTransport);
            $this->context->set($request, $verified, $payload, $callbackTransport);
        } catch (CallbackPayloadException $exception) {
            throw new HttpException(
                Response::HTTP_BAD_REQUEST,
                'Invalid CryptPays callback payload.',
                $exception,
            );
        }

        return $next($request);
    }

    private function verify(CallbackRequest $request): VerifiedCallback
    {
        try {
            return $this->verifiers->make($this->publicKeys->get())->verify($request);
        } catch (CallbackVerificationException $exception) {
            if (! $this->configuredBoolean('callback.refresh_public_key_on_verification_failure', true)) {
                throw $exception;
            }

            return $this->verifiers->make($this->publicKeys->refresh())->verify($request);
        }
    }

    private function transport(?string $routeTransport): CallbackTransport
    {
        $value = $routeTransport
            ?? $this->config->get('cryptpays.callback.transport', CallbackTransport::JsonPost->value);
        if (! is_string($value)) {
            throw new ConfigurationException('cryptpays.callback.transport must be a string.');
        }

        return CallbackTransport::tryFrom($value)
            ?? throw new ConfigurationException('cryptpays.callback.transport is unsupported.');
    }

    private function configuredBoolean(string $key, bool $default): bool
    {
        $value = $this->config->get('cryptpays.'.$key, $default);
        if (! is_bool($value)) {
            throw new ConfigurationException(sprintf('cryptpays.%s must be a boolean.', $key));
        }

        return $value;
    }

    private function singleHeader(Request $request, string $name): string
    {
        $values = $request->headers->all($name);

        if (count($values) !== 1 || ! is_string($values[0]) || str_contains($values[0], ',')) {
            throw new CallbackVerificationException(sprintf(
                'The callback %s header must occur exactly once.',
                $name,
            ));
        }

        return $values[0];
    }
}
