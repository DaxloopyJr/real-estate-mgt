<?php

namespace App\Support;

use App\Models\Organization;
use Illuminate\Support\Facades\Auth;

final class Currency
{
    private const SYMBOLS = [
        'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'JPY' => '¥', 'CNY' => '¥',
        'INR' => '₹', 'NGN' => '₦', 'GHS' => '₵', 'KES' => 'KSh',
        'TZS' => 'TSh', 'UGX' => 'USh', 'ZAR' => 'R', 'RWF' => 'FRw',
        'BIF' => 'FBu', 'ETB' => 'Br', 'AED' => 'د.إ', 'SAR' => '﷼',
        'CAD' => 'C$', 'AUD' => 'A$', 'NZD' => 'NZ$', 'CHF' => 'CHF',
        'SEK' => 'kr', 'NOK' => 'kr', 'DKK' => 'kr', 'BRL' => 'R$',
        'MXN' => 'MX$', 'ZMW' => 'ZK', 'MWK' => 'MK',
    ];

    /** @return array<string, string> */
    public static function choices(): array
    {
        return self::SYMBOLS;
    }

    public static function format(
        float|int|string|null $amount,
        Organization|string|null $currency = null,
        int $decimals = 2
    ): string {
        $code = self::code($currency);
        $symbol = self::SYMBOLS[$code] ?? $code;
        $number = number_format((float) ($amount ?? 0), $decimals);
        $spaced = strlen($symbol) > 1 && ! in_array($code, ['CAD', 'AUD', 'NZD', 'BRL', 'MXN', 'ZMW', 'MWK'], true);

        return $symbol.($spaced ? ' ' : '').$number;
    }

    public static function code(Organization|string|null $currency = null): string
    {
        $value = $currency instanceof Organization ? $currency->currency : $currency;
        $value ??= Auth::user()?->organization?->currency;
        $code = strtoupper(trim((string) ($value ?: 'USD')));

        return preg_match('/^[A-Z]{3}$/', $code) ? $code : 'USD';
    }

    public static function symbol(Organization|string|null $currency = null): string
    {
        $code = self::code($currency);

        return self::SYMBOLS[$code] ?? $code;
    }
}
