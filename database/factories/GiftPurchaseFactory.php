<?php

namespace Database\Factories;

use App\Models\GiftItem;
use App\Models\GiftPurchase;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<GiftPurchase>
 */
class GiftPurchaseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $gross = 200.00;
        $feePercent = 4.99;
        $feeAmount = round($gross * ($feePercent / 100), 2);
        $netAmount = round($gross - $feeAmount, 2);

        return [
            'wedding_id' => Wedding::factory(),
            'gift_item_id' => GiftItem::factory(),
            'guest_name' => fake()->name(),
            'guest_email' => fake()->safeEmail(),
            'guest_message' => fake()->sentence(10),
            'payment_method' => GiftPurchase::METHOD_PIX,
            'installments' => 1,
            'installment_amount' => $gross,
            'installment_interest_amount' => 0.00,
            'buyer_total_amount' => $gross,
            'card_brand' => null,
            'card_last_four' => null,
            'gross_amount' => $gross,
            'platform_fee_amount' => $feeAmount,
            'net_couple_amount' => $netAmount,
            'fee_percent_snapshot' => $feePercent,
            'fee_mode_snapshot' => Wedding::GIFT_FEE_MODE_ABSORB,
            'gateway_provider' => GiftPurchase::PROVIDER_ASAAS,
            'gateway_transaction_id' => 'pay_'.Str::lower(Str::random(24)),
            'gateway_status' => 'pending',
            'gateway_status_detail' => null,
            'pix_qr_code' => null,
            'pix_qr_code_base64' => null,
            'status' => GiftPurchase::STATUS_PENDING,
            'paid_at' => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => GiftPurchase::STATUS_PAID,
            'gateway_status' => 'approved',
            'paid_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => GiftPurchase::STATUS_FAILED,
            'gateway_status' => 'rejected',
            'gateway_status_detail' => 'cc_rejected_insufficient_amount',
            'paid_at' => null,
        ]);
    }
}
