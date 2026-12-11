<?php

namespace App\Services\Payments;

use App\Models\PlatformSetting;
use App\Services\Payments\Data\InstallmentOption;

class InstallmentCalculator
{
    /**
     * Calculate eligible installment options for a given gift base price.
     *
     * @return list<InstallmentOption>
     */
    public static function calculate(float $basePrice, ?PlatformSetting $settings = null): array
    {
        $resolvedSettings = $settings ?? PlatformSetting::current();
        $normalizedBase = round(max(0.0, $basePrice), 2);
        $maxInstallments = max(1, min(12, (int) $resolvedSettings->gift_card_max_installments));
        $minInstallmentAmount = max(0.01, (float) $resolvedSettings->gift_card_min_installment_amount);
        $monthlyPercent = max(0.0, (float) $resolvedSettings->gift_card_simulated_monthly_interest_percent);
        $monthlyRate = $monthlyPercent / 100;

        $options = [
            new InstallmentOption(
                installments: 1,
                installmentAmount: $normalizedBase,
                totalAmount: $normalizedBase,
                interestAmount: 0.0,
                monthlyInterestRate: 0.0,
                hasInterest: false,
                label: '1x de R$ '.self::formatBrl($normalizedBase).' sem juros',
            ),
        ];

        for ($count = 2; $count <= $maxInstallments; $count++) {
            $installmentAmount = $monthlyRate > 0.0
                ? round(
                    $normalizedBase * ($monthlyRate * pow(1 + $monthlyRate, $count)) / (pow(1 + $monthlyRate, $count) - 1),
                    2,
                )
                : round($normalizedBase / $count, 2);

            if ($installmentAmount < $minInstallmentAmount) {
                break;
            }

            $totalAmount = round($installmentAmount * $count, 2);
            $interestAmount = round(max(0.0, $totalAmount - $normalizedBase), 2);
            $hasInterest = $interestAmount > 0.0;

            $label = $hasInterest
                ? "{$count}x de R$ ".self::formatBrl($installmentAmount).' (total R$ '.self::formatBrl($totalAmount).')'
                : "{$count}x de R$ ".self::formatBrl($installmentAmount).' sem juros';

            $options[] = new InstallmentOption(
                installments: $count,
                installmentAmount: $installmentAmount,
                totalAmount: $totalAmount,
                interestAmount: $interestAmount,
                monthlyInterestRate: $hasInterest ? $monthlyPercent : 0.0,
                hasInterest: $hasInterest,
                label: $label,
            );
        }

        return $options;
    }

    public static function forInstallmentCount(
        float $basePrice,
        int $installments,
        ?PlatformSetting $settings = null,
    ): ?InstallmentOption {
        foreach (self::calculate($basePrice, $settings) as $option) {
            if ($option->installments === $installments) {
                return $option;
            }
        }

        return null;
    }

    public static function maxEligibleInstallments(float $basePrice, ?PlatformSetting $settings = null): int
    {
        $options = self::calculate($basePrice, $settings);

        return end($options)->installments ?? 1;
    }

    private static function formatBrl(float $amount): string
    {
        return number_format($amount, 2, ',', '.');
    }
}

