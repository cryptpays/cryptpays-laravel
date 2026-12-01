<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Callback;

use Closure;
use CryptPays\ValueObject\CallbackPublicKey;
use CryptPays\Webhook\CallbackVerifier;

final readonly class CallbackVerifierFactory
{
    public function __construct(
        private int $freshnessWindowSeconds,
        private ?Closure $clock = null,
    ) {}

    public function make(CallbackPublicKey $publicKey): CallbackVerifier
    {
        return new CallbackVerifier($publicKey, $this->freshnessWindowSeconds, $this->clock);
    }
}
