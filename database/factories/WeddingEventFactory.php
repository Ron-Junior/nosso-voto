<?php

namespace Database\Factories;

use App\Models\Wedding;
use App\Models\WeddingEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WeddingEvent>
 */
class WeddingEventFactory extends Factory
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
            'wedding_vendor_id' => null,
            'title' => fake()->sentence(3),
            'event_type' => WeddingEvent::TYPE_REUNIAO,
            'event_date' => now()->addDays(10)->toDateString(),
            'start_time' => '14:00',
            'end_time' => '15:00',
            'location' => 'Ateliê Central',
            'assigned_to' => WeddingEvent::ASSIGNED_AMBOS,
            'status' => WeddingEvent::STATUS_AGENDADO,
            'notes' => null,
            'created_by_side' => WeddingEvent::SIDE_COUPLE,
            'completed_at' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => WeddingEvent::STATUS_CONCLUIDO,
            'completed_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'status' => WeddingEvent::STATUS_CANCELADO,
            'completed_at' => null,
        ]);
    }

    public function byCerimonialista(): static
    {
        return $this->state(fn (): array => [
            'created_by_side' => WeddingEvent::SIDE_CERIMONIALISTA,
        ]);
    }
}
