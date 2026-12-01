<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Tests\Unit;

use Closure;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ApplicationOwnedCallbackLifecycleTest extends TestCase
{
    public function test_pending_received_first_records_pending_without_credit(): void
    {
        $ledger = new ApplicationOwnedCallbackLedger;

        $ledger->deliver('same-uuid', 'pending');

        self::assertSame('pending', $ledger->state('same-uuid'));
        self::assertSame(0, $ledger->credits('same-uuid'));
    }

    public function test_confirmed_after_pending_advances_the_same_uuid_once(): void
    {
        $ledger = new ApplicationOwnedCallbackLedger;
        $ledger->deliver('same-uuid', 'pending');

        $ledger->deliver('same-uuid', 'confirmed');

        self::assertSame('confirmed', $ledger->state('same-uuid'));
        self::assertSame(1, $ledger->credits('same-uuid'));
        self::assertSame(['same-uuid:pending', 'same-uuid:confirmed'], $ledger->receipts());
    }

    public function test_confirmed_without_pending_is_processed(): void
    {
        $ledger = new ApplicationOwnedCallbackLedger;

        $ledger->deliver('same-uuid', 'confirmed');

        self::assertSame('confirmed', $ledger->state('same-uuid'));
        self::assertSame(1, $ledger->credits('same-uuid'));
    }

    public function test_duplicate_pending_delivery_is_idempotent(): void
    {
        $ledger = new ApplicationOwnedCallbackLedger;
        $ledger->deliver('same-uuid', 'pending');

        $ledger->deliver('same-uuid', 'pending');

        self::assertSame(['same-uuid:pending'], $ledger->receipts());
        self::assertSame(0, $ledger->credits('same-uuid'));
    }

    public function test_duplicate_confirmed_delivery_never_credits_twice(): void
    {
        $ledger = new ApplicationOwnedCallbackLedger;
        $ledger->deliver('same-uuid', 'confirmed');

        $ledger->deliver('same-uuid', 'confirmed');

        self::assertSame(['same-uuid:confirmed'], $ledger->receipts());
        self::assertSame(1, $ledger->credits('same-uuid'));
    }

    public function test_delayed_pending_after_confirmation_cannot_downgrade_state(): void
    {
        $ledger = new ApplicationOwnedCallbackLedger;
        $ledger->deliver('same-uuid', 'confirmed');

        $ledger->deliver('same-uuid', 'pending');

        self::assertSame('confirmed', $ledger->state('same-uuid'));
        self::assertSame(1, $ledger->credits('same-uuid'));
    }

    public function test_concurrent_confirmed_delivery_is_serialized_and_retry_is_idempotent(): void
    {
        $ledger = new ApplicationOwnedCallbackLedger;
        $contended = false;

        $ledger->deliver('same-uuid', 'confirmed', afterLock: static function () use ($ledger, &$contended): void {
            try {
                $ledger->deliver('same-uuid', 'confirmed');
            } catch (RuntimeException) {
                $contended = true;
            }
        });
        $ledger->deliver('same-uuid', 'confirmed');

        self::assertTrue($contended);
        self::assertSame(1, $ledger->credits('same-uuid'));
    }

    public function test_transaction_failure_rolls_back_and_gateway_retry_can_process(): void
    {
        $ledger = new ApplicationOwnedCallbackLedger;

        try {
            $ledger->deliver('same-uuid', 'confirmed', failAfterWork: true);
            self::fail('Expected the application transaction to fail.');
        } catch (RuntimeException) {
            self::assertNull($ledger->state('same-uuid'));
            self::assertSame([], $ledger->receipts());
            self::assertSame(0, $ledger->credits('same-uuid'));
        }

        $ledger->deliver('same-uuid', 'confirmed');

        self::assertSame('confirmed', $ledger->state('same-uuid'));
        self::assertSame(1, $ledger->credits('same-uuid'));
    }
}

/**
 * Test-only model of the application-owned transaction described in the docs.
 * The package deliberately does not ship persistence or financial processing.
 */
final class ApplicationOwnedCallbackLedger
{
    /** @var array<string, true> */
    private array $receipts = [];

    /** @var array<string, 'pending'|'confirmed'> */
    private array $states = [];

    /** @var array<string, int> */
    private array $credits = [];

    private bool $locked = false;

    public function deliver(
        string $uuid,
        string $stage,
        bool $failAfterWork = false,
        ?Closure $afterLock = null,
    ): void {
        if ($this->locked) {
            throw new RuntimeException('The application-owned payment row is locked.');
        }
        if ($stage !== 'pending' && $stage !== 'confirmed') {
            throw new RuntimeException('Unknown callback stage.');
        }

        $snapshot = [$this->receipts, $this->states, $this->credits];
        $this->locked = true;

        try {
            $afterLock?->__invoke();
            $receiptKey = $uuid.':'.$stage;

            if (! isset($this->receipts[$receiptKey])) {
                $this->receipts[$receiptKey] = true;

                if ($stage === 'confirmed' && ($this->states[$uuid] ?? null) !== 'confirmed') {
                    $this->credits[$uuid] = ($this->credits[$uuid] ?? 0) + 1;
                    $this->states[$uuid] = 'confirmed';
                } elseif ($stage === 'pending' && ($this->states[$uuid] ?? null) !== 'confirmed') {
                    $this->states[$uuid] = 'pending';
                }
            }

            if ($failAfterWork) {
                throw new RuntimeException('Synthetic application transaction failure.');
            }
        } catch (RuntimeException $exception) {
            [$this->receipts, $this->states, $this->credits] = $snapshot;

            throw $exception;
        } finally {
            $this->locked = false;
        }
    }

    /** @return 'pending'|'confirmed'|null */
    public function state(string $uuid): ?string
    {
        return $this->states[$uuid] ?? null;
    }

    public function credits(string $uuid): int
    {
        return $this->credits[$uuid] ?? 0;
    }

    /** @return list<string> */
    public function receipts(): array
    {
        return array_keys($this->receipts);
    }
}
