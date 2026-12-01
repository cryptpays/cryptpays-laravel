<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Tests\Unit;

use CryptPays\Laravel\Tests\Fixtures\ConformanceFixture;
use PHPUnit\Framework\TestCase;

final class ConformanceFixtureTest extends TestCase
{
    private const PHP_RC_FIXTURE_SHA256 = 'd742343b6ff71ad8e1cefbcb414ae04e93185e08cd3713c1a1b5da5f633e79e7';

    public function test_fixture_is_the_finalized_php_sdk_contract(): void
    {
        $path = __DIR__.'/../Fixtures/conformance-v1.json';
        $fixture = ConformanceFixture::load();

        self::assertSame(self::PHP_RC_FIXTURE_SHA256, hash_file('sha256', $path));
        self::assertSame(1, $fixture['schema_version'] ?? null);
        self::assertSame('123e4567-e89b-42d3-a456-426614174000', $fixture['callbacks']['payloads']['pending']['uuid'] ?? null);
        self::assertSame(
            $fixture['callbacks']['payloads']['pending']['uuid'] ?? null,
            $fixture['callbacks']['payloads']['confirmed']['uuid'] ?? null,
        );
    }
}
