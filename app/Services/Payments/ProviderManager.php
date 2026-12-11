<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Services\Payments\Contracts\PaymentProviderInterface;
use DomainException;

/**
 * Resolves payment provider adapters. Escrow services depend on this
 * manager, never on a concrete gateway.
 */
class ProviderManager
{
    /**
     * @var array<string, class-string<PaymentProviderInterface>>
     */
    private const DRIVERS = [
        'sandbox' => SandboxPaymentProvider::class,
        'pesapal' => PesapalPaymentProvider::class,
        'selcom' => SelcomPaymentProvider::class,
        'mpesa' => MpesaPaymentProvider::class,
        'airtel' => AirtelPaymentProvider::class,
        'tigo' => TigoPaymentProvider::class,
        'bank' => BankTransferPaymentProvider::class,
        'stripe' => StripePaymentProvider::class,
    ];

    public function driver(string $code): PaymentProviderInterface
    {
        $code = strtolower($code);

        if (! isset(self::DRIVERS[$code])) {
            throw new DomainException('Unknown payment provider: '.$code);
        }

        if ($code !== 'sandbox' && ! (bool) config('escrow.providers.'.$code.'.enabled', false)) {
            throw new ProviderNotConfiguredException(sprintf(
                'Payment provider "%s" is not enabled in this environment. Configure its credentials and set %s_ENABLED=true, or use the sandbox provider. See docs/payment-providers.md.',
                $code,
                strtoupper($code),
            ));
        }

        return app(self::DRIVERS[$code]);
    }

    /**
     * @return list<string>
     */
    public static function available(): array
    {
        return array_values(array_filter(array_keys(self::DRIVERS), function (string $code) {
            return $code === 'sandbox'
                ? (bool) config('escrow.providers.sandbox.enabled', true)
                : (bool) config('escrow.providers.'.$code.'.enabled', false);
        }));
    }
}
