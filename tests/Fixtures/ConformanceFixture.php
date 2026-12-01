<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Tests\Fixtures;

use JsonException;
use RuntimeException;

final class ConformanceFixture
{
    /** @return array<string, mixed> */
    public static function load(): array
    {
        $contents = file_get_contents(__DIR__.'/conformance-v1.json');
        if (! is_string($contents)) {
            throw new RuntimeException('The conformance fixture could not be read.');
        }

        try {
            $fixture = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('The conformance fixture is invalid.', 0, $exception);
        }

        if (! is_array($fixture)) {
            throw new RuntimeException('The conformance fixture must be an object.');
        }

        return $fixture;
    }
}
