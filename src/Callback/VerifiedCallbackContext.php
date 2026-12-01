<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Callback;

use CryptPays\Enum\CallbackTransport;
use CryptPays\Webhook\CallbackPayload;
use CryptPays\Webhook\VerifiedCallback;
use Illuminate\Http\Request;
use LogicException;

final class VerifiedCallbackContext
{
    private const ATTRIBUTE = 'cryptpays.verified_callback';

    private const PAYLOAD_ATTRIBUTE = 'cryptpays.verified_callback_payload';

    private const TRANSPORT_ATTRIBUTE = 'cryptpays.verified_callback_transport';

    public function set(
        Request $request,
        VerifiedCallback $callback,
        ?CallbackPayload $payload = null,
        ?CallbackTransport $transport = null,
    ): void {
        $request->attributes->set(self::ATTRIBUTE, $callback);

        if ($payload !== null) {
            $request->attributes->set(self::PAYLOAD_ATTRIBUTE, $payload);
        }

        if ($transport !== null) {
            $request->attributes->set(self::TRANSPORT_ATTRIBUTE, $transport);
        }
    }

    public function get(Request $request): VerifiedCallback
    {
        $callback = $request->attributes->get(self::ATTRIBUTE);

        if (! $callback instanceof VerifiedCallback) {
            throw new LogicException('No verified CryptPays callback is available on this request.');
        }

        return $callback;
    }

    public function payload(Request $request): CallbackPayload
    {
        $payload = $request->attributes->get(self::PAYLOAD_ATTRIBUTE);

        if ($payload instanceof CallbackPayload) {
            return $payload;
        }

        return $this->get($request)->jsonPayload();
    }

    public function transport(Request $request): CallbackTransport
    {
        $transport = $request->attributes->get(self::TRANSPORT_ATTRIBUTE);

        if (! $transport instanceof CallbackTransport) {
            throw new LogicException('No verified CryptPays callback transport is available on this request.');
        }

        return $transport;
    }
}
