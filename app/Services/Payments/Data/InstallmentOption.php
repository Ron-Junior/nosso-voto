<?php

namespace App\Services\Payments\Data;

readonly class InstallmentOption
{
    public function __construct(
        public int $installments,
        public float $installmentAmount,
        public float $totalAmount,
        public float $interestAmount,
        public float $monthlyInterestRate,
        public bool $hasInterest,
        public string $label,
    ) {}

    /**
     * @return array{
     *     installments: int,
     *     installment_amount: float,
     *     total_amount: float,
     *     interest_amount: float,
     *     monthly_interest_rate: float,
     *     has_interest: bool,
     *     label: string,
     * }
     */
    public function toArray(): array
    {
        return [
            'installments' => $this->installments,
            'installment_amount' => $this->installmentAmount,
            'total_amount' => $this->totalAmount,
            'interest_amount' => $this->interestAmount,
            'monthly_interest_rate' => $this->monthlyInterestRate,
            'has_interest' => $this->hasInterest,
            'label' => $this->label,
        ];
    }
}
