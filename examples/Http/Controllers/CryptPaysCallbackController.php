<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CryptPaysCallbackReceipt;
use App\Models\CryptPaysPayment;
use CryptPays\Laravel\Callback\VerifiedCallbackContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class CryptPaysCallbackController
{
    public function __invoke(Request $request, VerifiedCallbackContext $callbacks): Response
    {
        $payload = $callbacks->payload($request);

        DB::transaction(static function () use ($payload): void {
            $payment = CryptPaysPayment::query()
                ->where('callback_uuid', $payload->uuid)
                ->lockForUpdate()
                ->firstOrFail();
            $stage = $payload->isConfirmed() ? 'confirmed' : 'pending';
            $receipt = CryptPaysCallbackReceipt::query()->firstOrCreate(
                ['uuid' => $payload->uuid, 'stage' => $stage],
                [
                    'coin' => $payload->coin,
                    'result' => $payload->result,
                    'pending' => $payload->pending,
                    'value_coin' => (string) $payload->valueCoin,
                ],
            );

            // A unique (uuid, stage) constraint makes redelivery idempotent.
            // Compare an existing receipt with the verified payload and reject
            // conflicting content instead of treating it as equivalent.
            if (! $receipt->wasRecentlyCreated) {
                if (
                    $receipt->coin !== $payload->coin
                    || $receipt->result !== $payload->result
                    || (bool) $receipt->pending !== $payload->pending
                    || (string) $receipt->value_coin !== (string) $payload->valueCoin
                ) {
                    throw new UnexpectedValueException('Conflicting CryptPays callback delivery.');
                }

                return;
            }

            // Validate the app-owned order, payout address, amount policy, and
            // transition before changing business state. A delayed pending
            // callback must never downgrade an already confirmed payment.
            if ($stage === 'pending') {
                if ($payment->status !== 'confirmed') {
                    $payment->update(['status' => 'pending']);
                }

                return;
            }

            if ($payment->status !== 'confirmed') {
                // Perform the application-owned credit or fulfilment with a
                // unique idempotency key derived from the callback UUID here.
                // Only mark confirmed in the same transaction after it succeeds.
                $payment->update(['status' => 'confirmed']);
            }
        });

        // CryptPays accepts exact HTTP 200 only. Exceptions and transaction
        // failures must escape so the gateway retries instead of acknowledging.
        return response('OK', Response::HTTP_OK);
    }
}
