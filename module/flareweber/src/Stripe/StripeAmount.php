<?php

namespace FlareWeber\Stripe;

/** Converts stored hundredths to Stripe's minor unit. Mirrors worker/src/lib/currency.ts. */
final class StripeAmount
{
    private const ZERO_DECIMAL = [
        'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
    ];

    private const THREE_DECIMAL = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];

    public static function to(int $cents, string $currency): int
    {
        $currency = strtoupper($currency);

        return match (true) {
            in_array($currency, self::ZERO_DECIMAL, true) => (int) round($cents / 100),
            in_array($currency, self::THREE_DECIMAL, true) => $cents * 10,
            default => $cents,
        };
    }

    public static function from(int $amount, string $currency): int
    {
        $currency = strtoupper($currency);

        return match (true) {
            in_array($currency, self::ZERO_DECIMAL, true) => $amount * 100,
            in_array($currency, self::THREE_DECIMAL, true) => (int) round($amount / 10),
            default => $amount,
        };
    }
}
