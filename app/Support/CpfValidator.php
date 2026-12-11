<?php

namespace App\Support;

class CpfValidator
{
    public static function digits(string $value): string
    {
        return preg_replace('/\D/', '', $value) ?? '';
    }

    public static function isValid(string $cpf): bool
    {
        $digits = self::digits($cpf);

        if (strlen($digits) !== 11 || preg_match('/^(\d)\1{10}$/', $digits) === 1) {
            return false;
        }

        for ($position = 9; $position < 11; $position++) {
            $sum = 0;

            for ($index = 0; $index < $position; $index++) {
                $sum += (int) $digits[$index] * (($position + 1) - $index);
            }

            $remainder = ((10 * $sum) % 11) % 10;

            if ((int) $digits[$position] !== $remainder) {
                return false;
            }
        }

        return true;
    }
}

