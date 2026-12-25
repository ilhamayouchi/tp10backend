<?php

namespace App\Support;

// Prix et totaux manipulés en centimes pour éviter les erreurs du float.
final class Money
{
    public const MAX_ORDER_CENTS = 9999999999; // DECIMAL(10,2)

    public static function toCents(string $decimal): int
    {
        [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function fromCents(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
