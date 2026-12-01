<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Facades;

use CryptPays\CryptPaysClient;
use CryptPays\Request\CreatePaymentRequest;
use CryptPays\Response\CurrencyCatalog;
use CryptPays\Response\CurrencyInfo;
use CryptPays\Response\Payment;
use CryptPays\Response\PaymentLogs;
use CryptPays\Response\PricingSchedule;
use CryptPays\ValueObject\CallbackPublicKey;
use Illuminate\Support\Facades\Facade;

/**
 * @method static CurrencyCatalog listCurrencies()
 * @method static CurrencyInfo getCurrencyInfo(string $ticker)
 * @method static Payment createPayment(CreatePaymentRequest $request)
 * @method static PricingSchedule getPricing()
 * @method static CallbackPublicKey getCallbackPublicKey()
 * @method static PaymentLogs getPaymentLogs(string $ticker, string $callbackUrl)
 */
final class CryptPays extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return CryptPaysClient::class;
    }
}
