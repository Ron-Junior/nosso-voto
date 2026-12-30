<?php

namespace Tests\Feature\Ui;

use App\Livewire\Ui\ModalHost;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingVendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ModalHostTest extends TestCase
{
    use RefreshDatabase;

    public function test_modal_host_renders_empty_and_executes_zero_queries_when_closed(): void
    {
        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        Livewire::test(ModalHost::class)
            ->assertOk()
            ->assertSet('activeModal', null)
            ->assertDontSeeHtml('role="dialog"');

        $this->assertCount(0, $queries);
    }

    public function test_modal_host_rejects_unregistered_modal_aliases(): void
    {
        Livewire::test(ModalHost::class)
            ->call('open', 'unknown.arbitrary-component')
            ->assertNotFound();
    }

    public function test_ui_blade_components_render_with_terracota_and_areia_tokens(): void
    {
        $statHtml = view('components.ui.stat-card', [
            'label' => 'Saldo Disponível',
            'value' => 'R$ 1.250,00',
            'accent' => 'sage',
            'slot' => '',
        ])->render();

        $this->assertStringContainsString('Saldo Disponível', $statHtml);
        $this->assertStringContainsString('tabular-nums', $statHtml);
        $this->assertStringContainsString('#5A8F7B', $statHtml);

        $badgeHtml = view('components.ui.badge', [
            'variant' => 'terracotta',
            'slot' => 'Fechado',
        ])->render();

        $this->assertStringContainsString('Fechado', $badgeHtml);
        $this->assertStringContainsString('#C25E38', $badgeHtml);
    }

    public function test_modal_host_mounts_and_closes_registered_couple_and_vendor_modals_on_demand(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);
        $vendor = WeddingVendor::factory()->create(['wedding_id' => $wedding->id, 'vendor_name' => 'Orquestra Sol']);
        $paymentItem = WeddingChecklistItem::factory()->create([
            'wedding_id' => $wedding->id,
            'wedding_vendor_id' => $vendor->id,
            'task_type' => WeddingChecklistItem::TASK_TYPE_VENDOR_PAYMENT,
        ]);

        $this->actingAs($couple);

        Livewire::test(ModalHost::class)
            ->dispatch('open-modal', modal: 'wedding.checklist-item', title: 'Adicionar Item')
            ->assertSee('Título do Item ou Tarefa')
            ->dispatch('close-modal')
            ->assertDontSee('Título do Item ou Tarefa')
            ->dispatch('open-modal', modal: 'wedding.checklist-payment', title: 'Atualizar Pagamento', params: ['itemId' => $paymentItem->id])
            ->assertSee('Valor Fechado (R$)')
            ->dispatch('close-modal')
            ->assertDontSee('Valor Fechado (R$)')
            ->dispatch('open-modal', modal: 'gifts.item-form', title: 'Novo Presente')
            ->assertSee('Título do Presente')
            ->dispatch('close-modal')
            ->assertDontSee('Título do Presente')
            ->dispatch('open-modal', modal: 'wedding.inspiration-form', title: 'Nova Inspiração')
            ->assertSee('Link do Pin ou Pasta (Pinterest)')
            ->dispatch('close-modal')
            ->assertDontSee('Link do Pin ou Pasta (Pinterest)');

        $vendorUser = User::factory()->vendor()->create();
        VendorProfile::factory()->create(['user_id' => $vendorUser->id]);
        $this->actingAs($vendorUser);

        Livewire::test(ModalHost::class)
            ->dispatch('open-modal', modal: 'vendor.schedule-entry', title: 'Novo Casamento')
            ->assertSee('Nomes dos Noivos')
            ->dispatch('close-modal')
            ->assertDontSee('Nomes dos Noivos')
            ->dispatch('open-modal', modal: 'vendor.block-dates', title: 'Bloquear Datas')
            ->assertSee('Tipo de Bloqueio')
            ->dispatch('close-modal')
            ->assertDontSee('Tipo de Bloqueio')
            ->dispatch('open-modal', modal: 'vendor.verification-checkout', title: 'Assinar Perfil Verificado', maxWidth: 'lg')
            ->assertSee('Continuar para página segura de pagamento')
            ->dispatch('close-modal')
            ->assertDontSee('Continuar para página segura de pagamento');
    }
}
