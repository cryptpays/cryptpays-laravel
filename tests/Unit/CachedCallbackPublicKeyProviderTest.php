<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Tests\Unit;

use CryptPays\Config\ClientConfig;
use CryptPays\CryptPaysClient;
use CryptPays\Exception\ConfigurationException;
use CryptPays\Exception\HttpException;
use CryptPays\Laravel\Callback\CachedCallbackPublicKeyProvider;
use CryptPays\Laravel\Tests\Fixtures\ConformanceFixture;
use CryptPays\Laravel\Tests\Fixtures\GoldenCallbackVector;
use CryptPays\Laravel\Tests\Support\MockHttpClient;
use CryptPays\Laravel\Tests\Support\NonLockingArrayStore;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

final class CachedCallbackPublicKeyProviderTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_remote_public_key_is_cached_with_explicit_ttl_and_can_be_invalidated(): void
    {
        [$provider, $transport] = $this->provider([
            $this->keyResponse(GoldenCallbackVector::PUBLIC_KEY),
            $this->keyResponse(GoldenCallbackVector::PUBLIC_KEY),
        ]);

        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $provider->get()->pem);
        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $provider->get()->pem);
        self::assertCount(1, $transport->requests);

        $provider->forget();

        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $provider->get()->pem);
        self::assertCount(2, $transport->requests);
    }

    public function test_expired_public_key_is_retrieved_again(): void
    {
        Carbon::setTestNow('2026-11-30 00:00:00 UTC');
        $fixtureKey = $this->fixturePublicKey();
        [$provider, $transport] = $this->provider([
            $this->keyResponse(GoldenCallbackVector::PUBLIC_KEY),
            $this->keyResponse($fixtureKey),
        ], ttlSeconds: 60);

        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $provider->get()->pem);
        Carbon::setTestNow('2026-11-30 00:01:01 UTC');

        self::assertSame($fixtureKey, $provider->get()->pem);
        self::assertCount(2, $transport->requests);
    }

    public function test_malformed_cached_key_is_evicted_and_replaced(): void
    {
        $cache = new Repository(new ArrayStore);
        $cache->put('cryptpays:test:key', 'not-a-public-key', 60);
        [$provider, $transport] = $this->provider(
            [$this->keyResponse(GoldenCallbackVector::PUBLIC_KEY)],
            cache: $cache,
        );

        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $provider->get()->pem);
        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $cache->get('cryptpays:test:key'));
        self::assertCount(1, $transport->requests);
    }

    public function test_non_string_cached_key_is_evicted_and_replaced(): void
    {
        $cache = new Repository(new ArrayStore);
        $cache->put('cryptpays:test:key', ['invalid'], 60);
        [$provider, $transport] = $this->provider(
            [$this->keyResponse(GoldenCallbackVector::PUBLIC_KEY)],
            cache: $cache,
        );

        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $provider->get()->pem);
        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $cache->get('cryptpays:test:key'));
        self::assertCount(1, $transport->requests);
    }

    public function test_refresh_is_locked_and_bounded_by_a_cooldown(): void
    {
        $store = new class extends ArrayStore
        {
            public int $lockCalls = 0;

            public function lock($name, $seconds = 0, $owner = null)
            {
                $this->lockCalls++;

                return parent::lock($name, $seconds, $owner);
            }
        };
        $fixtureKey = $this->fixturePublicKey();
        [$provider, $transport] = $this->provider([
            $this->keyResponse(GoldenCallbackVector::PUBLIC_KEY),
            $this->keyResponse($fixtureKey),
        ], cache: new Repository($store));

        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $provider->get()->pem);
        self::assertSame($fixtureKey, $provider->refresh()->pem);
        self::assertSame($fixtureKey, $provider->refresh()->pem);
        self::assertCount(2, $transport->requests);
        self::assertSame(3, $store->lockCalls);
    }

    public function test_workers_share_refresh_cooldown_and_refreshed_key(): void
    {
        $store = new ArrayStore;
        $cacheOne = new Repository($store);
        $cacheTwo = new Repository($store);
        $fixtureKey = $this->fixturePublicKey();
        [$providerOne, $transportOne] = $this->provider([
            $this->keyResponse(GoldenCallbackVector::PUBLIC_KEY),
            $this->keyResponse($fixtureKey),
        ], cache: $cacheOne);
        [$providerTwo, $transportTwo] = $this->provider([], cache: $cacheTwo);

        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $providerOne->get()->pem);
        self::assertSame($fixtureKey, $providerOne->refresh()->pem);
        self::assertSame($fixtureKey, $providerTwo->refresh()->pem);
        self::assertCount(2, $transportOne->requests);
        self::assertCount(0, $transportTwo->requests);
    }

    public function test_non_locking_cache_store_retains_bounded_refresh_behavior(): void
    {
        $fixtureKey = $this->fixturePublicKey();
        [$provider, $transport] = $this->provider([
            $this->keyResponse(GoldenCallbackVector::PUBLIC_KEY),
            $this->keyResponse($fixtureKey),
        ], cache: new Repository(new NonLockingArrayStore));

        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $provider->get()->pem);
        self::assertSame($fixtureKey, $provider->refresh()->pem);
        self::assertSame($fixtureKey, $provider->refresh()->pem);
        self::assertCount(2, $transport->requests);
    }

    public function test_public_key_retrieval_failure_is_propagated(): void
    {
        [$provider] = $this->provider([new Response(503)]);

        $this->expectException(HttpException::class);

        $provider->get();
    }

    public function test_configured_public_key_never_uses_remote_transport(): void
    {
        [$provider, $transport] = $this->provider([], configuredPublicKey: GoldenCallbackVector::PUBLIC_KEY);

        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $provider->get()->pem);
        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $provider->refresh()->pem);
        self::assertCount(0, $transport->requests);
    }

    public function test_disabled_cache_retrieves_on_get_and_refresh(): void
    {
        [$provider, $transport] = $this->provider([
            $this->keyResponse(GoldenCallbackVector::PUBLIC_KEY),
            $this->keyResponse(GoldenCallbackVector::PUBLIC_KEY),
        ], cacheEnabled: false);

        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $provider->get()->pem);
        self::assertSame(GoldenCallbackVector::PUBLIC_KEY, $provider->refresh()->pem);
        self::assertCount(2, $transport->requests);
    }

    public function test_empty_enabled_cache_key_is_rejected(): void
    {
        $this->expectException(ConfigurationException::class);

        $this->provider([], cacheKey: '');
    }

    public function test_cache_lifetime_is_bounded(): void
    {
        $this->expectException(ConfigurationException::class);

        $this->provider([], ttlSeconds: CachedCallbackPublicKeyProvider::MAX_TTL_SECONDS + 1);
    }

    public function test_refresh_cooldown_is_bounded(): void
    {
        $this->expectException(ConfigurationException::class);

        $this->provider(
            [],
            refreshCooldownSeconds: CachedCallbackPublicKeyProvider::MAX_REFRESH_COOLDOWN_SECONDS + 1,
        );
    }

    /**
     * @param  list<Response>  $responses
     * @return array{CachedCallbackPublicKeyProvider, MockHttpClient}
     */
    private function provider(
        array $responses,
        int $ttlSeconds = 60,
        ?Repository $cache = null,
        ?string $configuredPublicKey = null,
        int $refreshCooldownSeconds = 60,
        bool $cacheEnabled = true,
        string $cacheKey = 'cryptpays:test:key',
    ): array {
        $transport = new MockHttpClient($responses);
        $factory = new HttpFactory;
        $client = new CryptPaysClient($transport, $factory, $factory, new ClientConfig);

        return [
            new CachedCallbackPublicKeyProvider(
                $client,
                $cache ?? new Repository(new ArrayStore),
                $configuredPublicKey,
                $cacheEnabled,
                $cacheKey,
                $ttlSeconds,
                $refreshCooldownSeconds,
            ),
            $transport,
        ];
    }

    private function fixturePublicKey(): string
    {
        $fixture = ConformanceFixture::load();
        $publicKey = $fixture['callbacks']['public_key_pem'] ?? null;

        self::assertIsString($publicKey);

        return $publicKey;
    }

    private function keyResponse(string $publicKey): Response
    {
        return new Response(200, ['Content-Type' => 'text/plain'], $publicKey);
    }
}
