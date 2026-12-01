<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Contracts;

use CryptPays\ValueObject\CallbackPublicKey;

interface CallbackPublicKeyProvider
{
    public function get(): CallbackPublicKey;

    public function refresh(): CallbackPublicKey;

    public function forget(): void;
}
