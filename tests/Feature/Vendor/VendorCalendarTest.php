<?php

namespace Tests\Feature\Vendor;

use App\Livewire\Vendor\VendorSchedule;
use App\Models\User;
use App\Models\VendorBlockedDate;
use App\Models\VendorProfile;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class VendorCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_can_switch_between_list_and_calendar_navigate_months_keep_filters_and_view_undated_entries(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'business_name' => 'Foto Lumière',
            'category' => 'fotografia',
        ]);

        $currentMonthDate = CarbonImmutable::now()->startOfMonth()->addDays(14);
        $nextMonthDate = CarbonImmutable::now()->startOfMonth()->addMonth()->addDays(11);

        // Platform wedding in current month (contratado)
        $platformWedding = Wedding::factory()->create([
            'partner_1_name' => 'Camila',
            'partner_2_name' => 'Rafael',
            'wedding_date' => $currentMonthDate->toDateString(),
            'city' => 'Campinas',
            'state' => 'SP',
        ]);
        WeddingVendor::factory()->create([
            'wedding_id' => $platformWedding->id,
            'vendor_profile_id' => $profile->id,
            'created_by_side' => WeddingVendor::SIDE_COUPLE,
            'vendor_name' => $profile->business_name,
            'category' => 'fotografia',
            'event_date' => null,
            'status' => WeddingVendor::STATUS_CONTRACTED,
        ]);

        // Manual wedding in next month (quitado)
        WeddingVendor::factory()->autonomousForVendor($profile)->create([
            'couple_names' => 'Bianca & Eduardo',
            'event_date' => $nextMonthDate->toDateString(),
            'status' => WeddingVendor::STATUS_PAID,
        ]);

        // Undated manual wedding (em cotação)
        WeddingVendor::factory()->autonomousForVendor($profile)->create([
            'couple_names' => 'Casal Sem Data',
            'event_date' => null,
            'status' => WeddingVendor::STATUS_QUOTING,
        ]);

        $this->actingAs($vendorUser);

        $this->get(route('vendor.schedule', ['visualizacao' => 'calendar']))
            ->assertOk()
            ->assertSee('Calendário Mensal')
            ->assertSee('Dom')
            ->assertSee('Sáb')
            ->assertSee('Sem data definida')
            ->assertSee('Casal Sem Data')
            ->assertDontSee('100% Gratuito')
            ->assertDontSee('Sem mensalidades');

        $component = Livewire::test(VendorSchedule::class)
            ->assertSet('viewMode', 'list')
            ->call('setViewMode', 'calendar')
            ->assertSet('viewMode', 'calendar')
            ->assertSee('Camila & Rafael')
            ->assertSee('Casal Sem Data')
            ->call('selectDate', $currentMonthDate->toDateString())
            ->assertSee('Agenda de '.$currentMonthDate->format('d/m/Y'))
            ->assertSee('+ Novo Casamento em '.$currentMonthDate->format('d/m/Y'));

        // Navigate to next month and verify Bianca & Eduardo
        $component
            ->call('nextMonth')
            ->assertSet('calendarYear', (int) $nextMonthDate->year)
            ->assertSet('calendarMonth', (int) $nextMonthDate->month)
            ->assertSee('Bianca & Eduardo')
            ->call('previousMonth')
            ->assertSet('calendarYear', (int) $currentMonthDate->year)
            ->assertSet('calendarMonth', (int) $currentMonthDate->month)
            ->call('goToToday');

        // Filters stay synchronized between calendar and list modes
        $component
            ->set('statusFilter', WeddingVendor::STATUS_CONTRACTED)
            ->assertSee('Camila & Rafael')
            ->assertDontSee('Casal Sem Data')
            ->call('setViewMode', 'list')
            ->assertSet('statusFilter', WeddingVendor::STATUS_CONTRACTED)
            ->assertSee('Camila & Rafael')
            ->assertDontSee('Bianca & Eduardo')
            ->call('setViewMode', 'calendar')
            ->set('statusFilter', 'all')
            ->set('search', 'Sem Data')
            ->assertSee('Casal Sem Data')
            ->assertDontSee('Camila & Rafael');
    }

    public function test_calendar_highlights_multiple_weddings_conflict_and_allows_contextual_creation(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'business_name' => 'Som & Festa',
        ]);

        $targetDate = CarbonImmutable::now()->startOfMonth()->addDays(17);

        WeddingVendor::factory()->autonomousForVendor($profile)->create([
            'couple_names' => 'Helena & Lucas',
            'event_date' => $targetDate->toDateString(),
            'status' => WeddingVendor::STATUS_CONTRACTED,
        ]);

        WeddingVendor::factory()->autonomousForVendor($profile)->create([
            'couple_names' => 'Sofia & Gabriel',
            'event_date' => $targetDate->toDateString(),
            'status' => WeddingVendor::STATUS_PAID,
        ]);

        $this->actingAs($vendorUser);

        $component = Livewire::test(VendorSchedule::class)
            ->call('setViewMode', 'calendar')
            ->call('selectDate', $targetDate->toDateString())
            ->assertSeeHtml('data-date-conflict="'.$targetDate->toDateString().'"')
            ->assertSeeHtml('data-day-conflict-alert')
            ->assertSee('Conflito de agenda: 2 casamentos na mesma data')
            ->assertSee('Helena & Lucas')
            ->assertSee('Sofia & Gabriel');

        // Clicking contextual "+ Novo Casamento em DD/MM/AAAA" pre-fills event_date and allows saving a 3rd entry
        $component
            ->call('openNewScheduleModal', $targetDate->toDateString())
            ->assertSet('showScheduleModal', true)
            ->assertSet('event_date', $targetDate->toDateString())
            ->assertSeeHtml('data-same-day-wedding-warning')
            ->set('couple_names', 'Marina & Pedro')
            ->set('contracted_amount', '4500.00')
            ->set('paid_amount', '1000.00')
            ->set('status', WeddingVendor::STATUS_CONTRACTED)
            ->call('saveScheduleEntry')
            ->assertHasNoErrors()
            ->assertSee('Conflito de agenda: 3 casamentos na mesma data')
            ->assertSee('Marina & Pedro');
    }

    public function test_vendor_can_block_single_date_and_range_edit_reason_warn_on_conflict_and_unblock(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $profile = VendorProfile::factory()->create([
            'user_id' => $vendorUser->id,
            'business_name' => 'Atelier Floral',
        ]);

        $rangeStart = CarbonImmutable::now()->startOfMonth()->addMonth()->addDays(4);
        $rangeEnd = $rangeStart->addDays(4); // 5 days
        $singleDay = $rangeStart->addDays(10);

        $this->actingAs($vendorUser);

        $component = Livewire::test(VendorSchedule::class)
            ->call('setViewMode', 'calendar')
            ->call('openNewBlockModal', $singleDay->toDateString())
            ->assertSet('showBlockModal', true)
            ->assertSet('block_start_date', $singleDay->toDateString())
            ->set('block_end_date', $singleDay->toDateString())
            ->set('block_type', VendorBlockedDate::TYPE_PESSOAL)
            ->set('block_reason', 'Folga da equipe')
            ->call('saveBlockedDates')
            ->assertHasNoErrors()
            ->assertSet('showBlockModal', false)
            ->assertSee('Folga da equipe');

        $singleBlock = VendorBlockedDate::query()
            ->where('vendor_profile_id', $profile->id)
            ->whereDate('blocked_date', $singleDay->toDateString())
            ->firstOrFail();

        // Range over 31 days must be rejected
        $component
            ->call('openNewBlockModal', $rangeStart->toDateString())
            ->set('block_end_date', $rangeStart->addDays(31)->toDateString()) // 32 inclusive days
            ->call('saveBlockedDates')
            ->assertHasErrors(['block_end_date']);

        // Valid 5-day range succeeds via upsert
        $component
            ->set('block_end_date', $rangeEnd->toDateString())
            ->set('block_type', VendorBlockedDate::TYPE_INDISPONIVEL)
            ->set('block_reason', 'Férias de Julho')
            ->call('saveBlockedDates')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        $this->assertSame(6, VendorBlockedDate::query()->where('vendor_profile_id', $profile->id)->count());

        // Edit single block reason
        $component
            ->call('openEditBlockModal', $singleBlock->id)
            ->set('block_type', VendorBlockedDate::TYPE_EVENTO_EXTERNO)
            ->set('block_reason', 'Feira de Noivas')
            ->call('saveBlockedDates')
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Bloqueio de disponibilidade atualizado com sucesso.');

        $this->assertSame('Feira de Noivas', $singleBlock->fresh()->reason);

        // Creating a wedding on blocked date displays clear unavailability warning, still allows saving
        $component
            ->call('openNewScheduleModal', $singleDay->toDateString())
            ->assertSeeHtml('data-blocked-date-conflict')
            ->assertSee('Atenção: data marcada como indisponível')
            ->assertSee('Feira de Noivas')
            ->set('couple_names', 'Julia & Henrique')
            ->set('contracted_amount', '6000.00')
            ->set('paid_amount', '2000.00')
            ->call('saveScheduleEntry')
            ->assertHasNoErrors()
            ->assertSee('Julia & Henrique');

        $savedEntry = WeddingVendor::query()
            ->where('vendor_profile_id', $profile->id)
            ->where('couple_names', 'Julia & Henrique')
            ->firstOrFail();

        // Editing an existing entry onto another blocked date in the range also shows the conflict warning
        $component
            ->call('editScheduleEntry', $savedEntry->id)
            ->set('event_date', $rangeStart->toDateString())
            ->assertSeeHtml('data-blocked-date-conflict')
            ->assertSee('Férias de Julho')
            ->call('closeScheduleModal');

        // 1-click unblock from day panel
        $component
            ->call('selectDate', $singleDay->toDateString())
            ->call('deleteBlockedDate', $singleBlock->id)
            ->assertDispatched('toast');

        $this->assertDatabaseMissing('vendor_blocked_dates', ['id' => $singleBlock->id]);
    }

    public function test_vendor_cannot_view_edit_or_remove_blocked_dates_of_another_vendor(): void
    {
        $vendorA = User::factory()->vendor()->create();
        $profileA = VendorProfile::factory()->create(['user_id' => $vendorA->id]);
        $blockDate = CarbonImmutable::now()->startOfMonth()->addDays(19);

        $blockA = VendorBlockedDate::factory()->create([
            'vendor_profile_id' => $profileA->id,
            'blocked_date' => $blockDate->toDateString(),
            'reason' => 'Segredo do Fornecedor A',
        ]);

        $vendorB = User::factory()->vendor()->create();
        VendorProfile::factory()->create(['user_id' => $vendorB->id]);

        $this->actingAs($vendorB);

        Livewire::test(VendorSchedule::class)
            ->call('setViewMode', 'calendar')
            ->call('selectDate', $blockDate->toDateString())
            ->assertDontSee('Segredo do Fornecedor A')
            ->call('openEditBlockModal', $blockA->id)
            ->assertNotFound();

        Livewire::test(VendorSchedule::class)
            ->call('deleteBlockedDate', $blockA->id)
            ->assertNotFound();

        $this->assertDatabaseHas('vendor_blocked_dates', ['id' => $blockA->id]);
    }

    public function test_vendor_schedule_in_calendar_mode_skips_list_query_and_excludes_user_panel_snapshot_props(): void
    {
        $vendorUser = User::factory()->vendor()->create();
        $profile = VendorProfile::factory()->create(['user_id' => $vendorUser->id]);
        WeddingVendor::factory()->autonomousForVendor($profile)->create([
            'event_date' => now()->addDays(5)->toDateString(),
        ]);

        $this->actingAs($vendorUser);
        $component = Livewire::test(VendorSchedule::class)
            ->call('setViewMode', 'calendar');

        $snapshotData = $component->snapshot['data'] ?? [];
        foreach (['activeTab', 'banner_headline', 'business_name', 'profile_categories'] as $orphanKey) {
            $this->assertArrayNotHasKey($orphanKey, $snapshotData);
        }

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $component->call('nextMonth');

        $listModeQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'NULLS LAST'),
        );

        $this->assertCount(0, $listModeQueries);
    }
}
