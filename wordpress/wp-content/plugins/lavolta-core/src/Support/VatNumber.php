<?php

declare(strict_types=1);

namespace LaVolta\Support;

/** Italian Partita IVA: 11 digits, the last one a check digit (public algorithm). */
final class VatNumber
{
    public static function hasValidLength(string $digits): bool
    {
        return preg_match('/^\d{11}\z/', $digits) === 1;
    }

    /** True when the check digit matches. Expects 11 digits. */
    public static function hasValidCheckDigit(string $digits): bool
    {
        if (!self::hasValidLength($digits)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $digit = (int) $digits[$i];
            if ($i % 2 === 1) { // 2nd, 4th, ... digit: doubled, and 9 subtracted when it passes 9
                $digit *= 2;
                if ($digit > 9) {
                    $digit -= 9;
                }
            }
            $sum += $digit;
        }
        return (10 - $sum % 10) % 10 === (int) $digits[10];
    }
}
