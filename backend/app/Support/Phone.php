<?php

namespace App\Support;

/**
 * Malaysian mobile numbers in one format. Stored as +60123456789 (E.164), shown as +60 12-345 6789.
 * Accepts what people type: 012-345 6789, 0123456789, 60123456789, +60 12 345 6789.
 */
class Phone
{
    /** "+60" + "1" + 8 or 9 digits (012..., 011... numbers), or null if it is not a Malaysian mobile number. */
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $input);
        $local = match (true) {
            str_starts_with($digits, '60') => substr($digits, 2),
            str_starts_with($digits, '0') => substr($digits, 1),
            default => $digits,
        };

        return preg_match('/^1\d{8,9}$/', $local) ? '+60'.$local : null;
    }

    /** "+60 12-345 6789" (11-digit numbers: "+60 11-2345 6789"), or the value unchanged if it is not normalised. */
    public static function pretty(?string $phone): ?string
    {
        if ($phone === null || ! preg_match('/^\+60(1\d)(\d{3,4})(\d{4})$/', $phone, $m)) {
            return $phone;
        }

        return "+60 {$m[1]}-{$m[2]} {$m[3]}";
    }

    /** For admin search: "0123456789", "+60 12-345", "60123" all become the digits after the country code / leading 0. */
    public static function searchDigits(string $search): string
    {
        $digits = preg_replace('/\D/', '', $search);

        return preg_replace('/^(60|0)/', '', $digits);
    }
}
