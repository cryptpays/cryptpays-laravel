<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Tests\Unit;

use CryptPays\Laravel\Callback\VerifiedCallbackContext;
use Illuminate\Http\Request;
use LogicException;
use PHPUnit\Framework\TestCase;

final class VerifiedCallbackContextTest extends TestCase
{
    public function test_transport_is_unavailable_without_verified_middleware_context(): void
    {
        $this->expectException(LogicException::class);

        (new VerifiedCallbackContext)->transport(Request::create('/callback'));
    }
}
