<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Callback;

use CryptPays\CryptPaysClient;
use CryptPays\Exception\ConfigurationException;
use CryptPays\Exception\MalformedResponseException;
use CryptPays\Laravel\Contracts\CallbackPublicKeyProvider;
use CryptPays\ValueObject\CallbackPublicKey;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;

final readonly class CachedCallbackPublicKeyProvider implements CallbackPublicKeyProvider
{
    public const MAX_TTL_SECONDS = 86400;

    public const MAX_REFRESH_COOLDOWN_SECONDS = 3600;

    private const REFRESH_LOCK_SECONDS = 10;

    private const REFRESH_LOCK_WAIT_SECONDS = 5;

    public function __construct(
        private CryptPaysClient $client,
        private Repository $cache,
        private ?string $configuredPublicKey,
        private bool $cacheEnabled,
        private string $cacheKey,
        private int $ttlSeconds,
        private int $refreshCooldownSeconds = 60,
    ) {
        if ($this->cacheEnabled && trim($this->cacheKey) === '') {
            throw new ConfigurationException('The callback public-key cache key cannot be empty.');
        }

        if ($this->cacheEnabled && ($this->ttlSeconds < 1 || $this->ttlSeconds > self::MAX_TTL_SECONDS)) {
            throw new ConfigurationException(sprintf(
                'The callback public-key cache TTL must be between 1 and %d seconds.',
                self::MAX_TTL_SECONDS,
            ));
        }

        if ($this->cacheEnabled
            && ($this->refreshCooldownSeconds < 1
                || $this->refreshCooldownSeconds > self::MAX_REFRESH_COOLDOWN_SECONDS)) {
            throw new ConfigurationException(sprintf(
                'The callback public-key refresh cooldown must be between 1 and %d seconds.',
                self::MAX_REFRESH_COOLDOWN_SECONDS,
            ));
        }
    }

    public function get(): CallbackPublicKey
    {
        if ($this->configuredPublicKey !== null && trim($this->configuredPublicKey) !== '') {
            return new CallbackPublicKey($this->configuredPublicKey);
        }

        if (! $this->cacheEnabled) {
            return $this->client->getCallbackPublicKey();
        }

        $cached = $this->cachedPublicKey();
        if ($cached !== null) {
            return $cached;
        }

        return $this->withRefreshLock(fn (): CallbackPublicKey => $this->cachedPublicKey() ?? $this->fetchAndCache());
    }

    public function refresh(): CallbackPublicKey
    {
        if ($this->configuredPublicKey !== null && trim($this->configuredPublicKey) !== '') {
            return new CallbackPublicKey($this->configuredPublicKey);
        }

        if (! $this->cacheEnabled) {
            return $this->client->getCallbackPublicKey();
        }

        return $this->withRefreshLock(function (): CallbackPublicKey {
            $refreshKey = $this->cacheKey.':refresh-cooldown';
            if (! $this->cache->add($refreshKey, true, $this->refreshCooldownSeconds)) {
                return $this->cachedPublicKey() ?? $this->fetchAndCache();
            }

            return $this->fetchAndCache();
        });
    }

    public function forget(): void
    {
        if ($this->cacheEnabled) {
            $this->cache->forget($this->cacheKey);
        }
    }

    private function cachedPublicKey(): ?CallbackPublicKey
    {
        $pem = $this->cache->get($this->cacheKey);
        if ($pem === null) {
            return null;
        }

        if (! is_string($pem)) {
            $this->cache->forget($this->cacheKey);

            return null;
        }

        try {
            return new CallbackPublicKey($pem);
        } catch (MalformedResponseException) {
            $this->cache->forget($this->cacheKey);

            return null;
        }
    }

    private function fetchAndCache(): CallbackPublicKey
    {
        $publicKey = $this->client->getCallbackPublicKey();
        $this->cache->put($this->cacheKey, $publicKey->pem, $this->ttlSeconds);

        return $publicKey;
    }

    /** @param callable(): CallbackPublicKey $callback */
    private function withRefreshLock(callable $callback): CallbackPublicKey
    {
        $store = $this->cache->getStore();
        if (! $store instanceof LockProvider) {
            return $callback();
        }

        $publicKey = $store
            ->lock($this->cacheKey.':refresh-lock', self::REFRESH_LOCK_SECONDS)
            ->block(self::REFRESH_LOCK_WAIT_SECONDS, $callback);

        if (! $publicKey instanceof CallbackPublicKey) {
            throw new ConfigurationException('The callback public-key refresh returned an invalid value.');
        }

        return $publicKey;
    }
}
