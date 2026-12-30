<?php

namespace App\Services\Auth;

class PhoneNormalizer
{
    /**
     * Normalize a phone number to canonical digits (Zimbabwe-aware: 07... -> 2637...).
     */
    public static function canonical(?string $raw): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $raw);
        if ($digits === '') {
            return '';
        }

        // Zimbabwe local 10-digit mobile: 07XXXXXXXX -> 2637XXXXXXXX
        if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            return '263' . substr($digits, 1);
        }

        // Zimbabwe 9-digit mobile without leading 0: 7XXXXXXXX -> 2637XXXXXXXX
        if (strlen($digits) === 9 && str_starts_with($digits, '7')) {
            return '263' . $digits;
        }

        // 00263... -> 263...
        if (str_starts_with($digits, '00') && strlen($digits) > 10) {
            return substr($digits, 2);
        }

        return $digits;
    }

    /**
     * Return common format variants so lookups match regardless of how an admin typed the number.
     */
    public static function variants(?string $raw): array
    {
        $canonical = self::canonical($raw);
        if ($canonical === '') {
            return [];
        }

        $variants = [$canonical, '+' . $canonical];

        if (str_starts_with($canonical, '263') && strlen($canonical) === 12) {
            $local9 = substr($canonical, 3);
            $variants[] = '0' . $local9;
            $variants[] = $local9;
        }

        $trimmed = trim((string) $raw);
        if ($trimmed !== '') {
            $variants[] = $trimmed;
        }

        return array_values(array_unique($variants));
    }

    /**
     * Check whether two raw phone numbers represent the same mobile number.
     */
    public static function matches(?string $a, ?string $b): bool
    {
        $ca = self::canonical($a);
        $cb = self::canonical($b);

        if ($ca === '' || $cb === '') {
            return false;
        }

        return $ca === $cb;
    }
}
