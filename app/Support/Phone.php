<?php

namespace App\Support;

class Phone
{
    private const ARABIC = ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'];

    /** A Moroccan number as +212600000000, whatever the spaces and prefix. Null when it is not surely one: never guess. */
    public static function clean(string $phone): ?string
    {
        // Copied numbers often contain invisible marks.
        $phone = trim((string) preg_replace('/\p{Cf}/u', '', strtr($phone, self::ARABIC)));
        if (! preg_match('/^\+?[\d\s().\-]+$/uD', $phone)) {
            return null;
        }
        $digits = (string) preg_replace('/\D/', '', $phone);
        // A spreadsheet removes the first 0.
        $national = str_starts_with($phone, '+') ? '/^2120?([5-8]\d{8})$/D' : '/^(?:(?:00)?2120?|0)?([5-8]\d{8})$/D';

        return preg_match($national, $digits, $found) ? '+212'.$found[1] : null;
    }
}
