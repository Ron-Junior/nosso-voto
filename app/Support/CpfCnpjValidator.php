<?php

namespace App\Support;

class CpfCnpjValidator
{
    public static function digits(string $value): string
    {
        return preg_replace('/\D/', '', $value) ?? '';
    }

    public static function isValidCpf(string $value): bool
    {
        return CpfValidator::isValid($value);
    }

    public static function isValidCnpj(string $value): bool
    {
        $digits = self::digits($value);

        if (strlen($digits) !== 14 || preg_match('/^(\d)\1{13}$/', $digits) === 1) {
            return false;
        }

        $weightsFirst = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $sum = 0;

        for ($index = 0; $index < 12; $index++) {
            $sum += (int) $digits[$index] * $weightsFirst[$index];
        }

        $remainder = $sum % 11;
        $firstCheck = $remainder < 2 ? 0 : 11 - $remainder;

        if ((int) $digits[12] !== $firstCheck) {
            return false;
        }

        $weightsSecond = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $sum = 0;

        for ($index = 0; $index < 13; $index++) {
            $sum += (int) $digits[$index] * $weightsSecond[$index];
        }

        $remainder = $sum % 11;
        $secondCheck = $remainder < 2 ? 0 : 11 - $remainder;

        return (int) $digits[13] === $secondCheck;
    }

    public static function isValid(string $value): bool
    {
        $digits = self::digits($value);

        return match (strlen($digits)) {
            11 => self::isValidCpf($digits),
            14 => self::isValidCnpj($digits),
            default => false,
        };
    }
}
