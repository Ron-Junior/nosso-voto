<?php

namespace Database\Factories;

use App\Models\WalletWithdrawal;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WalletWithdrawal>
 */
class WalletWithdrawalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'wedding_id' => Wedding::factory(),
            'amount' => 150.00,
            'pix_key_type' => Wedding::PIX_KEY_CPF,
            'pix_key' => '123.456.789-00',
            'status' => WalletWithdrawal::STATUS_REQUESTED,
            'requested_at' => now(),
            'processed_at' => null,
        ];
    }

    public function approvedPaid(): static
    {
        return $this->state(fn (): array => [
            'status' => WalletWithdrawal::STATUS_APPROVED_PAID,
            'processed_at' => now(),
        ]);
    }
}
