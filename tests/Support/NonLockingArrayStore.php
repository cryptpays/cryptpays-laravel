<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Tests\Support;

use Illuminate\Contracts\Cache\Store;

final class NonLockingArrayStore implements Store
{
    /** @var array<string, array{value: mixed, expires_at: ?int}> */
    private array $items = [];

    public function get($key): mixed
    {
        $item = $this->items[$key] ?? null;
        if ($item === null) {
            return null;
        }

        if ($item['expires_at'] !== null && $item['expires_at'] <= time()) {
            unset($this->items[$key]);

            return null;
        }

        return $item['value'];
    }

    public function many(array $keys): array
    {
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = $this->get($key);
        }

        return $values;
    }

    public function put($key, $value, $seconds): bool
    {
        $this->items[$key] = [
            'value' => $value,
            'expires_at' => $seconds > 0 ? time() + (int) $seconds : null,
        ];

        return true;
    }

    public function putMany(array $values, $seconds): bool
    {
        foreach ($values as $key => $value) {
            $this->put($key, $value, $seconds);
        }

        return true;
    }

    public function increment($key, $value = 1): int|bool
    {
        $incremented = (int) ($this->get($key) ?? 0) + (int) $value;
        $this->forever($key, $incremented);

        return $incremented;
    }

    public function decrement($key, $value = 1): int|bool
    {
        return $this->increment($key, -((int) $value));
    }

    public function forever($key, $value): bool
    {
        return $this->put($key, $value, 0);
    }

    public function touch($key, $seconds): bool
    {
        $value = $this->get($key);
        if ($value === null) {
            return false;
        }

        return $this->put($key, $value, $seconds);
    }

    public function forget($key): bool
    {
        if (! array_key_exists($key, $this->items)) {
            return false;
        }

        unset($this->items[$key]);

        return true;
    }

    public function flush(): bool
    {
        $this->items = [];

        return true;
    }

    public function getPrefix(): string
    {
        return '';
    }
}
