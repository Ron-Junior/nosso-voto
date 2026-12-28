<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Modals\VendorFeeExemptionModal;
use App\Livewire\Admin\VendorFeeExemptions;
use App\Livewire\Ui\ModalHost;
use App\Models\User;
use App\Models\VendorFeeExemption;
use App\Models\VendorProfile;
use App\Services\VendorFeeExemptionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class VendorFeeExemptionsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_only_admin_can_access_vendor_fee_exemptions_route_and_modal(): void
    {
        $vendorProfile = VendorProfile::factory()->create();

        $this->get('/admin/fornecedores')->assertRedirect('/login');

        $couple = User::factory()->couple()->create();
        $this->actingAs($couple)->get('/admin/fornecedores')->assertForbidden();
        Livewire::test(VendorFeeExemptions::class)->assertForbidden();
        Livewire::test(VendorFeeExemptionModal::class, ['vendorProfileId' => $vendorProfile->id])->assertForbidden();

        $vendor = User::factory()->vendor()->create();
        $this->actingAs($vendor)->get('/admin/fornecedores')->assertForbidden();
        Livewire::test(VendorFeeExemptions::class)->assertForbidden();
        Livewire::test(VendorFeeExemptionModal::class, ['vendorProfileId' => $vendorProfile->id])->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)
            ->get('/admin/fornecedores')
            ->assertOk()
            ->assertSee('Fornecedores & Isenções de Taxas')
            ->assertSee('Configurações Globais')
            ->assertSee('Fornecedores & Isenções')
            ->assertSee($vendorProfile->business_name);
    }

    public function test_admin_can_grant_granular_and_bulk_exemptions_with_permanent_or_expiring_dates(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Clara']);
        $vendorProfile = VendorProfile::factory()->create(['business_name' => 'Atelier Sol Nascente']);

        $this->actingAs($admin);

        // Concessão granular permanente
        Livewire::test(VendorFeeExemptionModal::class, ['vendorProfileId' => $vendorProfile->id])
            ->set('selectedFeeTypes', [
                VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO,
                VendorFeeExemption::TYPE_PINTEREST_PAYWALL,
            ])
            ->set('expiresAt', '')
            ->set('reason', 'Parceiro fundador')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('vendor-fee-exemptions-updated')
            ->assertDispatched('toast')
            ->assertDispatched('close-modal');

        $this->assertTrue($vendorProfile->fresh()->hasFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO));
        $this->assertTrue($vendorProfile->fresh()->hasFeeExemption(VendorFeeExemption::TYPE_PINTEREST_PAYWALL));
        $this->assertFalse($vendorProfile->fresh()->hasFeeExemption(VendorFeeExemption::TYPE_REGIONAL_HIGHLIGHT));
        $this->assertFalse($vendorProfile->fresh()->hasFeeExemption(VendorFeeExemption::TYPE_BANNER_CYCLE));

        $savedPermanent = VendorFeeExemption::query()
            ->where('vendor_profile_id', $vendorProfile->id)
            ->where('fee_type', VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)
            ->firstOrFail();
        $this->assertNull($savedPermanent->expires_at);
        $this->assertSame('Parceiro fundador', $savedPermanent->reason);
        $this->assertSame($admin->id, $savedPermanent->granted_by_user_id);

        // Concessão em lote (todas as 4 taxas) com data de expiração (endOfDay)
        $targetDate = now()->addDays(15)->format('Y-m-d');

        Livewire::test(VendorFeeExemptionModal::class, ['vendorProfileId' => $vendorProfile->id])
            ->set('selectedFeeTypes', VendorFeeExemption::FEE_TYPES)
            ->set('expiresAt', $targetDate)
            ->set('reason', 'Campanha trimestral')
            ->call('save')
            ->assertHasNoErrors();

        foreach (VendorFeeExemption::FEE_TYPES as $feeType) {
            $exemption = $vendorProfile->fresh()->activeFeeExemption($feeType);
            $this->assertNotNull($exemption);
            $this->assertSame(
                Carbon::parse($targetDate)->endOfDay()->toDateTimeString(),
                $exemption->expires_at?->toDateTimeString(),
            );
            $this->assertSame('Campanha trimestral', $exemption->reason);
        }

        $this->assertDatabaseCount('vendor_fee_exemptions', 4);
    }

    public function test_exemptions_expire_automatically_and_can_be_regranted_without_violating_partial_unique_index(): void
    {
        $now = Carbon::parse('2026-12-20 12:00:00');
        Carbon::setTestNow($now);

        $admin = User::factory()->admin()->create();
        $vendorProfile = VendorProfile::factory()->create();
        $service = app(VendorFeeExemptionService::class);

        $originalExpiry = $now->copy()->addDays(5)->endOfDay();

        $service->syncExemptions(
            $vendorProfile,
            [VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO],
            $originalExpiry,
            'Cortesia inicial',
            $admin,
        );

        $firstRow = VendorFeeExemption::query()->firstOrFail();
        $this->assertTrue($vendorProfile->fresh()->hasFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO));

        // Avança o relógio além do vencimento (sem cron)
        Carbon::setTestNow($originalExpiry->copy()->addMinute());

        $this->assertFalse($vendorProfile->fresh()->hasFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO));
        $this->assertSame('Expirada', $firstRow->fresh()->statusLabel());

        // Re-concessão deve encerrar a linha expirada (revoked_at != null, revoked_by_user_id = null) e inserir nova
        $service->syncExemptions(
            $vendorProfile,
            [VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO],
            null,
            'Renovação vitalícia',
            $admin,
        );

        $this->assertDatabaseCount('vendor_fee_exemptions', 2);
        $firstRow->refresh();
        $this->assertNotNull($firstRow->revoked_at);
        $this->assertNull($firstRow->revoked_by_user_id);

        $activeRow = $vendorProfile->fresh()->activeFeeExemption(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO);
        $this->assertNotNull($activeRow);
        $this->assertNotSame($firstRow->id, $activeRow->id);
        $this->assertTrue($activeRow->isPermanent());
        $this->assertSame('Renovação vitalícia', $activeRow->reason);
    }

    public function test_individual_revocation_and_revoke_all_preserve_audit_history(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Auditor']);
        $vendorProfile = VendorProfile::factory()->create(['business_name' => 'Banda Harmonia']);
        $service = app(VendorFeeExemptionService::class);

        $this->actingAs($admin);

        $service->syncExemptions(
            $vendorProfile,
            [
                VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO,
                VendorFeeExemption::TYPE_REGIONAL_HIGHLIGHT,
                VendorFeeExemption::TYPE_BANNER_CYCLE,
            ],
            null,
            'Parceria anual',
            $admin,
        );

        // Revoga apenas banner_cycle via modal
        Livewire::test(VendorFeeExemptionModal::class, ['vendorProfileId' => $vendorProfile->id])
            ->set('selectedFeeTypes', [
                VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO,
                VendorFeeExemption::TYPE_REGIONAL_HIGHLIGHT,
            ])
            ->call('save')
            ->assertHasNoErrors();

        $revokedBanner = VendorFeeExemption::query()
            ->where('vendor_profile_id', $vendorProfile->id)
            ->where('fee_type', VendorFeeExemption::TYPE_BANNER_CYCLE)
            ->firstOrFail();
        $this->assertNotNull($revokedBanner->revoked_at);
        $this->assertSame($admin->id, $revokedBanner->revoked_by_user_id);
        $this->assertSame('Revogada', $revokedBanner->statusLabel());

        // Revoga todas as restantes via página administrativa
        Livewire::test(VendorFeeExemptions::class)
            ->call('revokeAll', $vendorProfile->id)
            ->assertDispatched('toast', message: 'Todas as isenções ativas de Banda Harmonia foram revogadas.');

        $this->assertCount(0, $vendorProfile->fresh()->activeFeeExemptions()->get());
        $this->assertDatabaseCount('vendor_fee_exemptions', 3);

        foreach (VendorFeeExemption::query()->where('vendor_profile_id', $vendorProfile->id)->get() as $row) {
            $this->assertNotNull($row->revoked_at);
            $this->assertSame($admin->id, $row->revoked_by_user_id);
        }
    }

    public function test_admin_can_search_filter_and_paginate_vendor_exemptions(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $exemptSoon = VendorProfile::factory()->create([
            'business_name' => 'Alpha Decorações',
            'city' => 'Campinas',
        ]);
        VendorFeeExemption::factory()->forFeeType(VendorFeeExemption::TYPE_VERIFIED_PORTFOLIO)->expiringIn(3)->create([
            'vendor_profile_id' => $exemptSoon->id,
            'granted_by_user_id' => $admin->id,
        ]);

        $exemptPermanent = VendorProfile::factory()->create([
            'business_name' => 'Beta Fotografia',
            'city' => 'Curitiba',
        ]);
        VendorFeeExemption::factory()->forFeeType(VendorFeeExemption::TYPE_PINTEREST_PAYWALL)->permanent()->create([
            'vendor_profile_id' => $exemptPermanent->id,
            'granted_by_user_id' => $admin->id,
        ]);

        VendorProfile::factory()->count(14)->create([
            'city' => 'Florianópolis',
        ]);

        // Paginação 15/página (total = 16)
        Livewire::test(VendorFeeExemptions::class)
            ->assertSee('Alpha Decorações')
            ->assertSee('Beta Fotografia')
            ->assertViewHas('vendors', fn ($paginator): bool => $paginator->total() === 16 && $paginator->perPage() === 15);

        // Filtro por busca textual
        Livewire::test(VendorFeeExemptions::class)
            ->set('search', 'Curitiba')
            ->assertSee('Beta Fotografia')
            ->assertDontSee('Alpha Decorações');

        // Filtro status = exempt
        Livewire::test(VendorFeeExemptions::class)
            ->set('statusFilter', 'exempt')
            ->assertSee('Alpha Decorações')
            ->assertSee('Beta Fotografia')
            ->assertViewHas('vendors', fn ($paginator): bool => $paginator->total() === 2);

        // Filtro status = non_exempt
        Livewire::test(VendorFeeExemptions::class)
            ->set('statusFilter', 'non_exempt')
            ->assertDontSee('Alpha Decorações')
            ->assertDontSee('Beta Fotografia')
            ->assertViewHas('vendors', fn ($paginator): bool => $paginator->total() === 14);

        // Filtro status = expiring_soon
        Livewire::test(VendorFeeExemptions::class)
            ->set('statusFilter', 'expiring_soon')
            ->assertSee('Alpha Decorações')
            ->assertDontSee('Beta Fotografia')
            ->assertViewHas('vendors', fn ($paginator): bool => $paginator->total() === 1);

        // Filtro por módulo
        Livewire::test(VendorFeeExemptions::class)
            ->set('feeTypeFilter', VendorFeeExemption::TYPE_PINTEREST_PAYWALL)
            ->assertSee('Beta Fotografia')
            ->assertDontSee('Alpha Decorações')
            ->assertViewHas('vendors', fn ($paginator): bool => $paginator->total() === 1);
    }

    public function test_opening_and_closing_exemption_modal_via_modal_host_causes_zero_parent_requeries(): void
    {
        $admin = User::factory()->admin()->create();
        $vendorProfile = VendorProfile::factory()->create(['business_name' => 'Buffet Ouro']);
        $this->actingAs($admin);

        // Página-pai montada
        $parent = Livewire::test(VendorFeeExemptions::class)->assertOk();
        $modalHost = Livewire::test(ModalHost::class)->assertOk();

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $modalHost
            ->dispatch('open-modal', modal: 'admin.vendor-fee-exemption', title: 'Gerenciar Isenções de Taxas', params: ['vendorProfileId' => $vendorProfile->id], maxWidth: 'lg')
            ->assertSee('Buffet Ouro')
            ->assertSee('Isentar de todas')
            ->dispatch('close-modal')
            ->assertDontSee('Salvar Isenções');

        // Apenas o modal carrega o vendor específico por id e o histórico; nenhuma query de listagem paginada/KPI da página-pai
        $paginationQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'from "vendor_profiles"')
                && (str_contains($sql, 'limit 15') || str_contains($sql, 'count(')),
        );

        $this->assertCount(0, $paginationQueries, 'Opening/closing the modal must not trigger parent VendorFeeExemptions queries.');

        $parent->assertOk();
    }

    public function test_admin_can_toggle_vendor_directory_visibility_and_filter_hidden_profiles(): void
    {
        $visibleVendor = VendorProfile::factory()->create(['business_name' => 'Fornecedor Aberto']);
        $targetVendor = VendorProfile::factory()->create(['business_name' => 'Conta Revisão Meta']);

        $couple = User::factory()->couple()->create();
        $vendorUser = User::factory()->vendor()->create();
        $admin = User::factory()->admin()->create();

        // Não-admins recebem 403
        $this->actingAs($couple);
        Livewire::test(VendorFeeExemptions::class)->assertForbidden();

        $this->actingAs($vendorUser);
        Livewire::test(VendorFeeExemptions::class)->assertForbidden();

        // Admin oculta, filtra e reexibe
        $this->actingAs($admin);

        Livewire::test(VendorFeeExemptions::class)
            ->assertSee('Fornecedor Aberto')
            ->assertSee('Conta Revisão Meta')
            ->call('toggleDirectoryVisibility', $targetVendor->id)
            ->assertDispatched('toast', message: 'Conta Revisão Meta foi ocultado da Vitrine pública. O link direto do perfil continua funcionando.')
            ->assertSee('Oculto na Vitrine')
            ->assertSee('Exibir na Vitrine')
            ->set('statusFilter', 'hidden')
            ->assertSee('Conta Revisão Meta')
            ->assertDontSee('Fornecedor Aberto')
            ->call('toggleDirectoryVisibility', $targetVendor->id)
            ->assertDispatched('toast', message: 'Conta Revisão Meta voltou a aparecer na Vitrine pública.')
            ->assertDontSee('Conta Revisão Meta');

        $this->assertTrue($visibleVendor->fresh()->is_hidden_from_directory === false);
        $this->assertFalse($targetVendor->fresh()->is_hidden_from_directory);
    }
}
