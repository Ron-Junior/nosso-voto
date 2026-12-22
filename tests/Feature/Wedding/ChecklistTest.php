<?php

namespace Tests\Feature\Wedding;

use App\Livewire\Ui\ModalHost;
use App\Livewire\Wedding\Access\CerimonialistaChecklistTab;
use App\Livewire\Wedding\CoupleChecklist;
use App\Livewire\Wedding\CoupleDashboard;
use App\Livewire\Wedding\Modals\ChecklistItemModal;
use App\Livewire\Wedding\Modals\ChecklistPaymentModal;
use App\Livewire\Wedding\VendorWeddingAccess;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingVendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ChecklistTest extends TestCase
{
    use RefreshDatabase;

    public function test_checklist_route_enforces_authentication_role_isolation_and_dashboard_guidelines(): void
    {
        $this->get('/checklist')->assertRedirect('/login');

        $vendor = User::factory()->vendor()->create();
        $this->actingAs($vendor)->get('/checklist')->assertForbidden();

        $coupleA = User::factory()->couple()->create(['name' => 'Laura & Thiago']);
        $weddingA = Wedding::factory()->create([
            'user_id' => $coupleA->id,
            'partner_1_name' => 'Laura',
            'partner_2_name' => 'Thiago',
        ]);

        $itemA = WeddingChecklistItem::factory()->create([
            'wedding_id' => $weddingA->id,
            'title' => 'Item Exclusivo Casal A',
        ]);

        $this->actingAs($coupleA)
            ->get('/checklist')
            ->assertOk()
            ->assertSee('Checklist')
            ->assertSee('Laura & Thiago')
            ->assertSee('Item Exclusivo Casal A')
            ->assertDontSee('100% Gratuito')
            ->assertDontSee('Sem mensalidades');

        $coupleB = User::factory()->couple()->create();
        Wedding::factory()->create(['user_id' => $coupleB->id]);

        $this->actingAs($coupleB);

        Livewire::test(CoupleChecklist::class)
            ->assertDontSee('Item Exclusivo Casal A')
            ->call('toggleItemCompleted', $itemA->id)
            ->assertNotFound();

        Livewire::test(ChecklistItemModal::class, ['itemId' => $itemA->id])
            ->assertNotFound();

        Livewire::test(CoupleChecklist::class)
            ->call('deleteItem', $itemA->id)
            ->assertNotFound();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/checklist')->assertForbidden();
    }

    public function test_timeline_phases_highlight_recommended_phase_and_flag_overdue_essentials(): void
    {
        $couple = User::factory()->couple()->create();
        // ~25 days away => recommended phase is '1_mes'
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'wedding_date' => now()->addDays(25)->toDateString(),
        ]);

        // Overdue essential item from '6_meses'
        WeddingChecklistItem::factory()->essential()->pending()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Fechar Traje do Noivo',
            'timeline_phase' => WeddingChecklistItem::PHASE_6_MESES,
        ]);

        // Optional item from '6_meses' should NOT count as overdue essential
        WeddingChecklistItem::factory()->optional()->pending()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Save the Date Digital',
            'timeline_phase' => WeddingChecklistItem::PHASE_6_MESES,
        ]);

        // Current phase essential item
        WeddingChecklistItem::factory()->essential()->pending()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Escrever Votos do Casamento',
            'timeline_phase' => WeddingChecklistItem::PHASE_1_MES,
        ]);

        $this->assertSame(WeddingChecklistItem::PHASE_1_MES, $wedding->recommendedChecklistPhase());
        $this->assertSame(WeddingChecklistItem::PHASE_12_MESES, WeddingChecklistItem::recommendedPhaseForDays(350));
        $this->assertSame(WeddingChecklistItem::PHASE_9_MESES, WeddingChecklistItem::recommendedPhaseForDays(240));
        $this->assertSame(WeddingChecklistItem::PHASE_6_MESES, WeddingChecklistItem::recommendedPhaseForDays(170));
        $this->assertSame(WeddingChecklistItem::PHASE_3_MESES, WeddingChecklistItem::recommendedPhaseForDays(90));
        $this->assertSame(WeddingChecklistItem::PHASE_1_MES, WeddingChecklistItem::recommendedPhaseForDays(25));
        $this->assertSame(WeddingChecklistItem::PHASE_SEMANA_GRANDE_DIA, WeddingChecklistItem::recommendedPhaseForDays(5));

        $this->actingAs($couple);

        Livewire::test(CoupleChecklist::class)
            ->assertSeeHtml('data-recommended-phase="1_mes"')
            ->assertSee('Fase Atual Recomendada: 1 mês antes (30 dias)')
            ->assertSeeHtml('data-checklist-overdue-alert')
            ->assertSee('Existe 1 item indispensável de fase anterior ainda pendente.')
            ->assertSee('Indispensáveis pendentes')
            ->call('setPhaseFilter', WeddingChecklistItem::PHASE_1_MES)
            ->assertSee('Escrever Votos do Casamento')
            ->assertDontSee('Fechar Traje do Noivo')
            ->call('setPhaseFilter', 'all')
            ->call('setEssentialFilter', 'essential')
            ->assertSee('Fechar Traje do Noivo')
            ->assertSee('Escrever Votos do Casamento')
            ->assertDontSee('Save the Date Digital')
            ->call('setEssentialFilter', 'optional')
            ->assertSee('Save the Date Digital')
            ->assertDontSee('Escrever Votos do Casamento');
    }

    public function test_couple_can_seed_suggestions_without_duplicating_existing_vendors_and_crud_any_item(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'wedding_date' => now()->addDays(120)->toDateString(),
        ]);

        // Pre-existing buffet vendor should auto-sync and avoid duplicating generic buffet contract suggestion
        WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Buffet Delícia',
            'category' => 'buffet',
            'status' => WeddingVendor::STATUS_CONTRACTED,
            'contracted_amount' => 15000.00,
            'paid_amount' => 5000.00,
        ]);

        $this->actingAs($couple);

        $component = Livewire::test(CoupleChecklist::class)
            ->assertSee('Carregar sugestões do Grande Dia')
            ->call('loadDefaultSuggestions')
            ->assertDispatched('toast')
            ->assertSee('Escrever os Votos de Casamento')
            ->assertSee('Encomendar mimos de pista / chinelos personalizados')
            ->assertSee('Fechar contrato: Buffet Delícia')
            ->assertDontSee('Fechar contrato: Buffet & Gastronomia');

        $votos = $wedding->checklistItems()
            ->where('title', 'Escrever os Votos de Casamento')
            ->firstOrFail();
        $chinelos = $wedding->checklistItems()
            ->where('title', 'Encomendar mimos de pista / chinelos personalizados')
            ->firstOrFail();

        $this->assertTrue($votos->is_essential);
        $this->assertFalse($chinelos->is_essential);

        // Couple can remove a seeded optional item they do not want (mimos de pista / chinelos)
        $component
            ->call('deleteItem', $chinelos->id)
            ->assertDispatched('toast')
            ->assertDontSeeHtml("data-checklist-item=\"{$chinelos->id}\"");

        $this->assertDatabaseMissing('wedding_checklist_items', ['id' => $chinelos->id]);

        // Couple can create a custom item and edit its essential/phase classification via on-demand modal
        Livewire::test(ModalHost::class)
            ->dispatch('open-modal', modal: 'wedding.checklist-item', title: 'Adicionar Item ao Checklist')
            ->assertSee('Título do Item ou Tarefa')
            ->dispatch('close-modal')
            ->assertDontSee('Título do Item ou Tarefa');

        Livewire::test(ChecklistItemModal::class)
            ->set('title', 'Placa de boas-vindas personalizada')
            ->set('timeline_phase', WeddingChecklistItem::PHASE_3_MESES)
            ->set('category', WeddingChecklistItem::CATEGORY_ITENS_GRANDE_DIA)
            ->set('is_essential', false)
            ->set('quantity_needed', 1)
            ->set('notes', 'Encomendar em acrílico fosco.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('checklist-updated')
            ->assertDispatched('toast', message: 'Item adicionado ao checklist com sucesso.')
            ->assertDispatched('close-modal');

        $component->dispatch('checklist-updated')
            ->assertSee('Placa de boas-vindas personalizada');

        $customItem = $wedding->checklistItems()
            ->where('title', 'Placa de boas-vindas personalizada')
            ->firstOrFail();

        $this->assertFalse($customItem->is_essential);
        $this->assertSame(WeddingChecklistItem::PHASE_3_MESES, $customItem->timeline_phase);

        Livewire::test(ChecklistItemModal::class, ['itemId' => $customItem->id])
            ->assertSet('itemId', $customItem->id)
            ->set('is_essential', true)
            ->set('timeline_phase', WeddingChecklistItem::PHASE_1_MES)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('checklist-updated')
            ->assertDispatched('toast', message: 'Item do checklist atualizado com sucesso.')
            ->assertDispatched('close-modal');

        $customItem->refresh();
        $this->assertTrue($customItem->is_essential);
        $this->assertSame(WeddingChecklistItem::PHASE_1_MES, $customItem->timeline_phase);
    }

    public function test_quantity_controls_and_quick_toggle_transition_statuses_and_update_progress(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'wedding_date' => now()->addDays(60)->toDateString(),
        ]);

        $favors = WeddingChecklistItem::factory()->optional()->pending()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Lembrancinhas de Mel',
            'timeline_phase' => WeddingChecklistItem::PHASE_3_MESES,
            'quantity_needed' => 3,
            'quantity_acquired' => 0,
        ]);

        $rings = WeddingChecklistItem::factory()->essential()->pending()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Alianças Gravadas',
            'timeline_phase' => WeddingChecklistItem::PHASE_3_MESES,
            'quantity_needed' => 1,
            'quantity_acquired' => 0,
        ]);

        $this->actingAs($couple);

        $component = Livewire::test(CoupleChecklist::class)
            ->assertSee('0 de 2 itens prontos')
            ->assertSee('0 de 1 indispensáveis prontos')
            ->assertSee('0%');

        // Incrementing 0 -> 1 of 3 transitions to em_andamento ("Completando")
        $component
            ->call('incrementQuantity', $favors->id)
            ->assertDispatched('toast')
            ->assertSee('1 / 3');

        $favors->refresh();
        $this->assertSame(1, $favors->quantity_acquired);
        $this->assertSame(WeddingChecklistItem::STATUS_EM_ANDAMENTO, $favors->status);
        $this->assertNull($favors->completed_at);

        // Decrementing 1 -> 0 transitions back to pendente
        $component->call('decrementQuantity', $favors->id);
        $favors->refresh();
        $this->assertSame(0, $favors->quantity_acquired);
        $this->assertSame(WeddingChecklistItem::STATUS_PENDENTE, $favors->status);

        // Quick checkbox "Já temos" fills quantity_acquired = quantity_needed and sets completed_at
        $component
            ->call('toggleItemCompleted', $favors->id)
            ->assertDispatched('toast')
            ->assertSee('3 / 3')
            ->assertSee('1 de 2 itens prontos')
            ->assertSee('50%');

        $favors->refresh();
        $this->assertSame(3, $favors->quantity_acquired);
        $this->assertSame(WeddingChecklistItem::STATUS_CONCLUIDO, $favors->status);
        $this->assertNotNull($favors->completed_at);

        // Mark unit item as em_andamento then concluido
        $component
            ->call('setItemStatus', $rings->id, WeddingChecklistItem::STATUS_EM_ANDAMENTO)
            ->call('toggleItemCompleted', $rings->id)
            ->assertSee('2 de 2 itens prontos')
            ->assertSee('1 de 1 indispensáveis prontos')
            ->assertSee('100%');

        $rings->refresh();
        $this->assertSame(WeddingChecklistItem::STATUS_CONCLUIDO, $rings->status);
        $this->assertSame(1, $rings->quantity_acquired);
        $this->assertNotNull($rings->completed_at);
    }

    public function test_wedding_vendors_sync_bidirectionally_with_checklist_and_dashboard_shows_summary(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'wedding_date' => now()->addDays(90)->toDateString(),
            'estimated_budget' => 50000.00,
        ]);

        // Creating a quoting vendor creates contract (em_andamento) + payment (pendente) items
        $vendor = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Foto Luz & Arte',
            'category' => 'fotografia',
            'status' => WeddingVendor::STATUS_QUOTING,
            'contracted_amount' => 8000.00,
            'paid_amount' => 0.00,
        ]);

        $contractItem = $wedding->checklistItems()
            ->where('wedding_vendor_id', $vendor->id)
            ->where('task_type', WeddingChecklistItem::TASK_TYPE_VENDOR_CONTRACT)
            ->firstOrFail();
        $paymentItem = $wedding->checklistItems()
            ->where('wedding_vendor_id', $vendor->id)
            ->where('task_type', WeddingChecklistItem::TASK_TYPE_VENDOR_PAYMENT)
            ->firstOrFail();

        $this->assertSame(WeddingChecklistItem::STATUS_EM_ANDAMENTO, $contractItem->status);
        $this->assertSame(WeddingChecklistItem::STATUS_PENDENTE, $paymentItem->status);

        // Updating vendor to contracted + partial payment updates checklist automatically
        $vendor->update([
            'status' => WeddingVendor::STATUS_CONTRACTED,
            'paid_amount' => 3000.00,
        ]);

        $contractItem->refresh();
        $paymentItem->refresh();
        $this->assertSame(WeddingChecklistItem::STATUS_CONCLUIDO, $contractItem->status);
        $this->assertNotNull($contractItem->completed_at);
        $this->assertSame(WeddingChecklistItem::STATUS_EM_ANDAMENTO, $paymentItem->status);

        $this->actingAs($couple);

        // Recording full payment from /checklist settles vendor and updates checklist + /painel
        Livewire::test(CoupleChecklist::class)
            ->assertSee('Pago:')
            ->assertSee('R$ 3.000,00')
            ->assertSee('R$ 8.000,00');

        Livewire::test(ChecklistPaymentModal::class, ['itemId' => $paymentItem->id])
            ->set('paidAmount', '8000.00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('checklist-updated')
            ->assertDispatched('toast', message: 'Pagamento de Foto Luz & Arte atualizado (Quitado).')
            ->assertDispatched('close-modal');

        $vendor->refresh();
        $paymentItem->refresh();
        $this->assertSame(WeddingVendor::STATUS_PAID, $vendor->status);
        $this->assertSame('8000.00', (string) $vendor->paid_amount);
        $this->assertSame(WeddingChecklistItem::STATUS_CONCLUIDO, $paymentItem->status);
        $this->assertNotNull($paymentItem->completed_at);

        // CoupleDashboard shows compact checklist summary widget
        Livewire::test(CoupleDashboard::class)
            ->assertSee('Checklist do Grande Dia')
            ->assertSee('2')
            ->assertSee('100%')
            ->assertSee('Abrir Checklist');

        // Deleting vendor cleans up auto-synced vendor tasks
        $vendor->delete();
        $this->assertDatabaseMissing('wedding_checklist_items', ['id' => $contractItem->id]);
        $this->assertDatabaseMissing('wedding_checklist_items', ['id' => $paymentItem->id]);
    }

    public function test_cerimonialista_token_can_view_and_update_checklist_without_pix_leak_and_non_cerimonialista_is_blocked(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'pix_key_type' => Wedding::PIX_KEY_EMAIL,
            'pix_key' => 'pix-privado@casal.com.br',
        ]);

        $cerimonialista = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Assessoria Harmonia',
            'category' => 'cerimonialista',
        ]);

        $fotografia = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Studio Momento',
            'category' => 'fotografia',
        ]);

        $checklistItem = WeddingChecklistItem::factory()->essential()->pending()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Confirmar mesa do bolo montada',
            'timeline_phase' => WeddingChecklistItem::PHASE_SEMANA_GRANDE_DIA,
            'quantity_needed' => 2,
            'quantity_acquired' => 0,
        ]);

        $otherWedding = Wedding::factory()->create();
        $otherItem = WeddingChecklistItem::factory()->create([
            'wedding_id' => $otherWedding->id,
            'title' => 'Item Secreto Outro Casamento',
        ]);

        $this->get(route('vendor.wedding.access', $cerimonialista->invite_token))
            ->assertOk()
            ->assertSee('Checklist do Grande Dia')
            ->assertDontSee('Item Secreto Outro Casamento')
            ->assertDontSee('pix-privado@casal.com.br')
            ->assertDontSee('Chave Pix')
            ->assertDontSee('Carteira de Presentes');

        $this->get(route('vendor.wedding.access', $cerimonialista->invite_token).'?aba=checklist')
            ->assertOk()
            ->assertSee('Checklist do Grande Dia')
            ->assertSee('Confirmar mesa do bolo montada')
            ->assertDontSee('Item Secreto Outro Casamento')
            ->assertDontSee('pix-privado@casal.com.br')
            ->assertDontSee('Chave Pix')
            ->assertDontSee('Carteira de Presentes');

        Livewire::test(VendorWeddingAccess::class, ['token' => $cerimonialista->invite_token])
            ->call('setActiveSection', 'checklist')
            ->assertSee('Confirmar mesa do bolo montada');

        Livewire::test(CerimonialistaChecklistTab::class, ['token' => $cerimonialista->invite_token])
            ->assertSee('Confirmar mesa do bolo montada')
            ->call('incrementChecklistItemQuantity', $checklistItem->id)
            ->assertDispatched('toast')
            ->assertSee('1 / 2')
            ->call('toggleChecklistItemCompleted', $checklistItem->id)
            ->assertDispatched('toast')
            ->assertSee('2 / 2')
            ->call('toggleChecklistItemCompleted', $otherItem->id)
            ->assertNotFound();

        $checklistItem->refresh();
        $this->assertSame(WeddingChecklistItem::STATUS_CONCLUIDO, $checklistItem->status);
        $this->assertSame(2, $checklistItem->quantity_acquired);

        // Non-cerimonialista vendor token cannot see or mutate checklist items
        $this->get(route('vendor.wedding.access', $fotografia->invite_token))
            ->assertOk()
            ->assertDontSee('Confirmar mesa do bolo montada');

        Livewire::test(CerimonialistaChecklistTab::class, ['token' => $fotografia->invite_token])
            ->assertForbidden();

        Livewire::test(VendorWeddingAccess::class, ['token' => $fotografia->invite_token])
            ->call('setActiveSection', 'checklist')
            ->assertForbidden();
    }

    public function test_couple_checklist_does_not_query_vendors_when_modal_is_closed(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);
        WeddingVendor::factory()->count(2)->create(['wedding_id' => $wedding->id]);
        WeddingChecklistItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Fechar Buffet',
        ]);

        $this->actingAs($couple);
        $component = Livewire::test(CoupleChecklist::class);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $component
            ->set('search', 'Buffet')
            ->call('setEssentialFilter', 'essential');

        $vendorSelectQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'wedding_vendors') && str_contains($sql, 'vendor_name'),
        );

        $this->assertCount(0, $vendorSelectQueries);
    }
}
