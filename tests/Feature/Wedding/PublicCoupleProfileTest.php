<?php

namespace Tests\Feature\Wedding;

use App\Models\GiftItem;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicCoupleProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_couple_profile_renders_briefing_with_noindex_and_single_wedding_query(): void
    {
        $couple = User::factory()->couple()->create([
            'email' => 'privado-casal@exemplo.com.br',
        ]);
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'partner_1_name' => 'Helena',
            'partner_2_name' => 'Rafael',
            'wedding_date' => now()->addDays(45)->toDateString(),
            'state' => 'SP',
            'city' => 'Campinas',
            'venue_name' => 'Fazenda Serra Dourada',
            'estimated_guests' => 180,
            'wedding_style' => Wedding::STYLE_CAMPO,
            'couple_brief' => 'Casamento diurno ao ar livre com paleta terracota e música acústica.',
            'public_profile_enabled' => true,
            'estimated_budget' => 98765.43,
            'pix_key' => 'CHAVE_PIX_SUPER_SECRETA_999',
        ]);

        WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Fornecedor Interno Privado',
            'contracted_amount' => 15432.10,
        ]);

        GiftItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Presente Privado Lua de Mel',
            'base_price' => 2500.00,
        ]);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $response = $this->get(route('couple.public-profile', ['slug' => $wedding->slug]));

        $response->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSeeHtml('<meta name="robots" content="noindex, nofollow">')
            ->assertSee('Helena & Rafael')
            ->assertSee($wedding->wedding_date->format('d/m/Y'))
            ->assertSee('Campinas - SP')
            ->assertSee('Campinas e Região')
            ->assertSee('Fazenda Serra Dourada')
            ->assertSee('180 convidados')
            ->assertSee('No Campo / Fazenda')
            ->assertSee('Casamento diurno ao ar livre com paleta terracota e música acústica.')
            // Strict privacy assertions
            ->assertDontSee('98.765,43')
            ->assertDontSee('98765')
            ->assertDontSee('CHAVE_PIX_SUPER_SECRETA_999')
            ->assertDontSee('Fornecedor Interno Privado')
            ->assertDontSee('15.432,10')
            ->assertDontSee('Presente Privado Lua de Mel')
            ->assertDontSee('privado-casal@exemplo.com.br');

        $weddingQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'from "weddings"'),
        );
        $this->assertCount(1, $weddingQueries, 'PublicCoupleProfile must execute exactly 1 query on weddings.');

        $forbiddenQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'wedding_vendors')
                || str_contains($sql, 'gift_items')
                || str_contains($sql, 'gift_purchases')
                || str_contains($sql, 'wallet_withdrawals')
                || str_contains($sql, 'wedding_checklist_items')
                || str_contains($sql, 'wedding_events')
                || str_contains($sql, 'from "users"'),
        );
        $this->assertCount(0, $forbiddenQueries, 'PublicCoupleProfile must never query private tables.');
    }

    public function test_public_couple_profile_returns_404_when_disabled_or_missing(): void
    {
        $disabledWedding = Wedding::factory()->create([
            'public_profile_enabled' => false,
        ]);

        $this->get(route('couple.public-profile', ['slug' => $disabledWedding->slug]))
            ->assertNotFound();

        $this->get(route('couple.public-profile', ['slug' => 'slug-inexistente-999']))
            ->assertNotFound();
    }
}
