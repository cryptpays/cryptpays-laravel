<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use CryptPays\CryptPaysClient;
use CryptPays\Enum\CallbackTransport;
use CryptPays\Request\CreatePaymentRequest;
use Illuminate\Contracts\View\View;
use RuntimeException;

final class CryptPaysCheckoutController
{
    public function __invoke(CryptPaysClient $cryptPays): View
    {
        $currency = $cryptPays->listCurrencies()->get('bep20_usdt');
        if ($currency === null) {
            throw new RuntimeException('The selected payment currency is unavailable.');
        }

        $payment = $cryptPays->createPayment(new CreatePaymentRequest(
            ticker: $currency->ticker,
            callbackUrl: 'https://merchant.example/api/cryptpays/callback?order_reference=opaque-random-reference',
            addressOut: '0x1111111111111111111111111111111111111111',
            notifyPending: true,
            callbackTransport: CallbackTransport::JsonPost,
        ));

        return view('checkout.cryptpays', compact('currency', 'payment'));
    }
}
