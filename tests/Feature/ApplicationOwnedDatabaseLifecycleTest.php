<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Tests\Feature;

use CryptPays\Laravel\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class ApplicationOwnedDatabaseLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('merchant_payments', static function (Blueprint $table): void {
            $table->id();
            $table->uuid('callback_uuid')->unique();
            $table->string('status');
            $table->unsignedInteger('confirmed_effects')->default(0);
        });
        Schema::create('callback_receipts', static function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid');
            $table->string('stage');
            $table->string('payload_hash', 64);
            $table->unique(['uuid', 'stage']);
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('callback_receipts');
        Schema::dropIfExists('merchant_payments');

        parent::tearDown();
    }

    public function test_pending_then_confirmed_uses_one_uuid_without_suppressing_confirmation(): void
    {
        $this->seedPayment();

        $this->deliver('pending');
        $this->deliver('confirmed');

        self::assertSame('confirmed', $this->payment()->status);
        self::assertSame(1, $this->payment()->confirmed_effects);
        self::assertSame(2, DB::table('callback_receipts')->count());
    }

    public function test_confirmed_first_and_duplicate_confirmed_apply_one_effect(): void
    {
        $this->seedPayment();

        $this->deliver('confirmed');
        $this->deliver('confirmed');

        self::assertSame('confirmed', $this->payment()->status);
        self::assertSame(1, $this->payment()->confirmed_effects);
        self::assertSame(1, DB::table('callback_receipts')->count());
    }

    public function test_duplicate_pending_is_idempotent(): void
    {
        $this->seedPayment();

        $this->deliver('pending');
        $this->deliver('pending');

        self::assertSame('pending', $this->payment()->status);
        self::assertSame(0, $this->payment()->confirmed_effects);
        self::assertSame(1, DB::table('callback_receipts')->count());
    }

    public function test_delayed_pending_cannot_downgrade_confirmed_payment(): void
    {
        $this->seedPayment();

        $this->deliver('confirmed');
        $this->deliver('pending');

        self::assertSame('confirmed', $this->payment()->status);
        self::assertSame(1, $this->payment()->confirmed_effects);
        self::assertSame(2, DB::table('callback_receipts')->count());
    }

    public function test_transaction_failure_rolls_back_receipt_and_effect_before_retry(): void
    {
        $this->seedPayment();

        try {
            $this->deliver('confirmed', failAfterWork: true);
            self::fail('Expected the application-owned transaction to fail.');
        } catch (RuntimeException) {
            self::assertSame('created', $this->payment()->status);
            self::assertSame(0, $this->payment()->confirmed_effects);
            self::assertSame(0, DB::table('callback_receipts')->count());
        }

        $this->deliver('confirmed');

        self::assertSame('confirmed', $this->payment()->status);
        self::assertSame(1, $this->payment()->confirmed_effects);
    }

    private function seedPayment(): void
    {
        DB::table('merchant_payments')->insert([
            'callback_uuid' => '123e4567-e89b-42d3-a456-426614174000',
            'status' => 'created',
            'confirmed_effects' => 0,
        ]);
    }

    private function deliver(string $stage, bool $failAfterWork = false): void
    {
        DB::transaction(static function () use ($stage, $failAfterWork): void {
            $uuid = '123e4567-e89b-42d3-a456-426614174000';
            $payment = DB::table('merchant_payments')
                ->where('callback_uuid', $uuid)
                ->lockForUpdate()
                ->first();

            if ($payment === null) {
                throw new RuntimeException('Synthetic merchant payment is missing.');
            }

            $payloadHash = hash('sha256', $uuid.':'.$stage);
            $existing = DB::table('callback_receipts')
                ->where('uuid', $uuid)
                ->where('stage', $stage)
                ->first();

            if ($existing !== null) {
                if (! hash_equals($existing->payload_hash, $payloadHash)) {
                    throw new RuntimeException('Conflicting synthetic callback receipt.');
                }

                return;
            }

            DB::table('callback_receipts')->insert([
                'uuid' => $uuid,
                'stage' => $stage,
                'payload_hash' => $payloadHash,
            ]);

            if ($stage === 'pending' && $payment->status !== 'confirmed') {
                DB::table('merchant_payments')->where('callback_uuid', $uuid)->update(['status' => 'pending']);
            }

            if ($stage === 'confirmed' && $payment->status !== 'confirmed') {
                DB::table('merchant_payments')->where('callback_uuid', $uuid)->update([
                    'status' => 'confirmed',
                    'confirmed_effects' => $payment->confirmed_effects + 1,
                ]);
            }

            if ($failAfterWork) {
                throw new RuntimeException('Synthetic application transaction failure.');
            }
        });
    }

    private function payment(): object
    {
        return DB::table('merchant_payments')->sole();
    }
}
