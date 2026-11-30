<?php

namespace Database\Factories;

use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WeddingChecklistItem>
 */
class WeddingChecklistItemFactory extends Factory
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
            'task_type' => WeddingChecklistItem::TASK_TYPE_GENERAL,
            'title' => fake()->sentence(3),
            'category' => WeddingChecklistItem::CATEGORY_ITENS_GRANDE_DIA,
            'timeline_phase' => WeddingChecklistItem::PHASE_1_MES,
            'is_essential' => true,
            'status' => WeddingChecklistItem::STATUS_PENDENTE,
            'quantity_needed' => 1,
            'quantity_acquired' => 0,
            'assigned_to' => WeddingChecklistItem::ASSIGNED_AMBOS,
            'due_date' => null,
            'notes' => null,
            'display_order' => 0,
            'completed_at' => null,
        ];
    }

    public function essential(): static
    {
        return $this->state(fn (): array => ['is_essential' => true]);
    }

    public function optional(): static
    {
        return $this->state(fn (): array => ['is_essential' => false]);
    }

    public function pending(): static
    {
        return $this->state(fn (): array => [
            'status' => WeddingChecklistItem::STATUS_PENDENTE,
            'quantity_acquired' => 0,
            'completed_at' => null,
        ]);
    }

    public function inProgress(): static
    {
        return $this->state(fn (): array => [
            'status' => WeddingChecklistItem::STATUS_EM_ANDAMENTO,
            'completed_at' => null,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => WeddingChecklistItem::STATUS_CONCLUIDO,
            'quantity_acquired' => max(1, (int) ($attributes['quantity_needed'] ?? 1)),
            'completed_at' => now(),
        ]);
    }
}
