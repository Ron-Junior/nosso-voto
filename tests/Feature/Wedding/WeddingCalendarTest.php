<?php

namespace Tests\Feature\Wedding;

use App\Livewire\Wedding\Access\CerimonialistaCalendarTab;
use App\Livewire\Wedding\CoupleCalendar;
use App\Livewire\Wedding\CoupleDashboard;
use App\Livewire\Wedding\VendorWeddingAccess;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingEvent;
use App\Models\WeddingVendor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class WeddingCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_couple_calendar_route_enforces_authentication_role_isolation_and_dashboard_guidelines(): void
    {
        $this->get('/calendario')->assertRedirect('/login');

        $vendor = User::factory()->vendor()->create();
        $this->actingAs($vendor)->get('/calendario')->assertForbidden();

        $coupleA = User::factory()->couple()->create(['name' => 'Ana & Lucas']);
        $weddingA = Wedding::factory()->create([
            'user_id' => $coupleA->id,
            'partner_1_name' => 'Ana',
            'partner_2_name' => 'Lucas',
        ]);

        $eventA = WeddingEvent::factory()->create([
            'wedding_id' => $weddingA->id,
            'title' => 'Reunião Exclusiva Casal A',
            'event_date' => CarbonImmutable::now()->startOfMonth()->addDays(12)->toDateString(),
        ]);

        $this->actingAs($coupleA)
            ->get('/calendario')
            ->assertOk()
            ->assertSee('Calendário — Ana & Lucas')
            ->assertSee('Reunião Exclusiva Casal A')
            ->assertDontSee('100% Gratuito')
            ->assertDontSee('Sem mensalidades');

        $coupleB = User::factory()->couple()->create();
        Wedding::factory()->create(['user_id' => $coupleB->id]);

        $this->actingAs($coupleB);

        Livewire::test(CoupleCalendar::class)
            ->assertDontSee('Reunião Exclusiva Casal A')
            ->call('openEditEventModal', $eventA->id)
            ->assertNotFound();

        Livewire::test(CoupleCalendar::class)
            ->call('toggleEventCompleted', $eventA->id)
            ->assertNotFound();

        Livewire::test(CoupleCalendar::class)
            ->call('deleteEvent', $eventA->id)
            ->assertNotFound();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/calendario')->assertOk();
    }

    public function test_couple_can_switch_views_jump_to_wedding_month_and_perform_full_event_crud_with_filters(): void
    {
        $couple = User::factory()->couple()->create();
        $weddingDate = CarbonImmutable::now()->startOfMonth()->addMonths(3)->addDays(19);

        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'partner_1_name' => 'Mariana',
            'partner_2_name' => 'Thiago',
            'wedding_date' => $weddingDate->toDateString(),
            'venue_name' => 'Fazenda Vista Alegre',
        ]);

        $buffetVendor = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Buffet Sabor Real',
            'category' => 'buffet',
        ]);

        $selectedDay = CarbonImmutable::now()->startOfMonth()->addDays(14);

        // Two events on the same day with different start times to verify ordering
        WeddingEvent::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Prova do Terno (tarde)',
            'event_type' => WeddingEvent::TYPE_PROVA,
            'event_date' => $selectedDay->toDateString(),
            'start_time' => '16:00',
            'end_time' => '17:00',
        ]);

        $this->actingAs($couple);

        $component = Livewire::test(CoupleCalendar::class)
            ->assertSet('viewMode', 'calendar')
            ->call('openNewEventModal', $selectedDay->toDateString())
            ->assertSet('showEventModal', true)
            ->assertSet('event_date', $selectedDay->toDateString())
            ->set('title', 'Degustação do Buffet')
            ->set('event_type', WeddingEvent::TYPE_DEGUSTACAO)
            ->set('start_time', '10:30')
            ->set('end_time', '12:00')
            ->set('location', 'Rua das Flores, 200')
            ->set('assigned_to', WeddingEvent::ASSIGNED_AMBOS)
            ->set('wedding_vendor_id', $buffetVendor->id)
            ->call('saveEvent')
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: 'Compromisso adicionado ao calendário.')
            ->assertSeeHtmlInOrder([
                'Degustação do Buffet',
                'Prova do Terno (tarde)',
            ]);

        $createdEvent = WeddingEvent::query()
            ->where('wedding_id', $wedding->id)
            ->where('title', 'Degustação do Buffet')
            ->firstOrFail();

        $this->assertSame(WeddingEvent::SIDE_COUPLE, $createdEvent->created_by_side);
        $this->assertNull($createdEvent->completed_at);

        // Edit, complete (sets completed_at), reopen (clears completed_at), cancel, filter and list mode
        $component
            ->call('openEditEventModal', $createdEvent->id)
            ->set('title', 'Degustação Oficial do Buffet')
            ->call('saveEvent')
            ->assertHasNoErrors()
            ->call('toggleEventCompleted', $createdEvent->id)
            ->assertDispatched('toast');

        $this->assertSame(WeddingEvent::STATUS_CONCLUIDO, $createdEvent->fresh()->status);
        $this->assertNotNull($createdEvent->fresh()->completed_at);

        $component->call('toggleEventCompleted', $createdEvent->id);
        $this->assertSame(WeddingEvent::STATUS_AGENDADO, $createdEvent->fresh()->status);
        $this->assertNull($createdEvent->fresh()->completed_at);

        $component
            ->call('cancelEvent', $createdEvent->id)
            ->assertSee('Cancelado');
        $this->assertSame(WeddingEvent::STATUS_CANCELADO, $createdEvent->fresh()->status);

        // Filter by type and switch to list mode
        $component
            ->set('typeFilter', WeddingEvent::TYPE_PROVA)
            ->assertSee('Prova do Terno (tarde)')
            ->assertDontSee('Degustação Oficial do Buffet')
            ->set('typeFilter', 'all')
            ->set('statusFilter', WeddingEvent::STATUS_CANCELADO)
            ->assertSee('Degustação Oficial do Buffet')
            ->assertDontSee('Prova do Terno (tarde)')
            ->set('statusFilter', 'all')
            ->call('setViewMode', 'list')
            ->assertSet('viewMode', 'list')
            ->assertSee('Grande Dia')
            ->assertSee('Degustação Oficial do Buffet');

        // Jump to wedding month ("Ir para o mês do Grande Dia")
        $component
            ->call('goToWeddingDate')
            ->assertSet('viewMode', 'calendar')
            ->assertSet('calendarYear', (int) $weddingDate->year)
            ->assertSet('calendarMonth', (int) $weddingDate->month)
            ->assertSet('selectedDate', $weddingDate->toDateString())
            ->assertSeeHtml('data-wedding-day="'.$weddingDate->toDateString().'"')
            ->assertSee('Casamento de Mariana & Thiago');

        // Delete event
        $component->call('deleteEvent', $createdEvent->id);
        $this->assertDatabaseMissing('wedding_events', ['id' => $createdEvent->id]);
    }

    public function test_event_validation_rejects_invalid_time_ranges_and_cross_wedding_vendors(): void
    {
        $coupleA = User::factory()->couple()->create();
        Wedding::factory()->create(['user_id' => $coupleA->id]);

        $weddingB = Wedding::factory()->create();
        $vendorFromWeddingB = WeddingVendor::factory()->create(['wedding_id' => $weddingB->id]);

        $date = CarbonImmutable::now()->startOfMonth()->addDays(10)->toDateString();

        $this->actingAs($coupleA);

        // end_time without start_time
        Livewire::test(CoupleCalendar::class)
            ->call('openNewEventModal', $date)
            ->set('title', 'Reunião Inválida 1')
            ->set('end_time', '15:00')
            ->call('saveEvent')
            ->assertHasErrors(['start_time']);

        // end_time equal to or before start_time
        Livewire::test(CoupleCalendar::class)
            ->call('openNewEventModal', $date)
            ->set('title', 'Reunião Inválida 2')
            ->set('start_time', '15:00')
            ->set('end_time', '14:30')
            ->call('saveEvent')
            ->assertHasErrors(['end_time']);

        Livewire::test(CoupleCalendar::class)
            ->call('openNewEventModal', $date)
            ->set('title', 'Reunião Inválida 3')
            ->set('start_time', '15:00')
            ->set('end_time', '15:00')
            ->call('saveEvent')
            ->assertHasErrors(['end_time']);

        // wedding_vendor_id belonging to another wedding
        Livewire::test(CoupleCalendar::class)
            ->call('openNewEventModal', $date)
            ->set('title', 'Reunião Inválida 4')
            ->set('wedding_vendor_id', $vendorFromWeddingB->id)
            ->call('saveEvent')
            ->assertHasErrors(['wedding_vendor_id']);

        $this->assertDatabaseCount('wedding_events', 0);
    }

    public function test_checklist_due_dates_appear_in_calendar_and_couple_dashboard_shows_next_3_scheduled_events(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);

        $dueDate = CarbonImmutable::now()->startOfMonth()->addDays(15);

        WeddingChecklistItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Entregar documentos no cartório',
            'due_date' => $dueDate->toDateString(),
            'status' => WeddingChecklistItem::STATUS_PENDENTE,
        ]);

        // 4 future scheduled events + 1 completed + 1 past => dashboard shows only next 3 scheduled
        WeddingEvent::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Evento Passado',
            'event_date' => now()->subDays(2)->toDateString(),
            'status' => WeddingEvent::STATUS_AGENDADO,
        ]);

        WeddingEvent::factory()->completed()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Evento Já Concluído',
            'event_date' => now()->addDay()->toDateString(),
        ]);

        WeddingEvent::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Compromisso 1 Próximo',
            'event_date' => now()->addDays(2)->toDateString(),
            'start_time' => '09:00',
        ]);

        WeddingEvent::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Compromisso 2 Próximo',
            'event_date' => now()->addDays(2)->toDateString(),
            'start_time' => '14:00',
        ]);

        WeddingEvent::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Compromisso 3 Próximo',
            'event_date' => now()->addDays(5)->toDateString(),
            'start_time' => '11:00',
        ]);

        WeddingEvent::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Compromisso 4 Distante',
            'event_date' => now()->addDays(9)->toDateString(),
        ]);

        $this->actingAs($couple);

        // CoupleCalendar displays checklist due date as "Prazo do Checklist"
        Livewire::test(CoupleCalendar::class)
            ->call('selectDate', $dueDate->toDateString())
            ->assertSee('Prazo do Checklist')
            ->assertSee('Entregar documentos no cartório')
            ->set('typeFilter', 'checklist')
            ->assertSee('Entregar documentos no cartório');

        // CoupleDashboard displays next 3 scheduled events and link to /calendario
        Livewire::test(CoupleDashboard::class)
            ->assertSeeHtml('data-upcoming-events-card')
            ->assertSee('Abrir Calendário')
            ->assertSee(route('calendar.index'))
            ->assertSeeHtmlInOrder([
                'Compromisso 1 Próximo',
                'Compromisso 2 Próximo',
                'Compromisso 3 Próximo',
            ])
            ->assertDontSee('Compromisso 4 Distante')
            ->assertDontSee('Evento Já Concluído')
            ->assertDontSee('Evento Passado');
    }

    public function test_cerimonialista_collaborates_on_wedding_calendar_while_other_categories_are_blocked(): void
    {
        $couple = User::factory()->couple()->create(['name' => 'Bianca & Igor']);
        $weddingDate = CarbonImmutable::now()->startOfMonth()->addMonth()->addDays(18);
        $wedding = Wedding::factory()->create([
            'user_id' => $couple->id,
            'partner_1_name' => 'Bianca',
            'partner_2_name' => 'Igor',
            'wedding_date' => $weddingDate->toDateString(),
        ]);

        $cerimonialista = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Assessoria Harmonia',
            'category' => 'cerimonialista',
        ]);

        $photographer = WeddingVendor::factory()->create([
            'wedding_id' => $wedding->id,
            'vendor_name' => 'Estúdio Click',
            'category' => 'fotografia',
        ]);

        $dueDate = CarbonImmutable::now()->startOfMonth()->addDays(11);
        WeddingChecklistItem::factory()->create([
            'wedding_id' => $wedding->id,
            'title' => 'Confirmar lista final de padrinhos',
            'due_date' => $dueDate->toDateString(),
        ]);

        $eventDate = CarbonImmutable::now()->startOfMonth()->addDays(16);

        // Cerimonialista views calendar tab, sees checklist deadline, creates, edits and completes event
        Livewire::test(VendorWeddingAccess::class, ['token' => $cerimonialista->invite_token])
            ->assertSee('Calendário do Casamento')
            ->assertDontSee('Chave Pix')
            ->assertDontSee('Carteira de Presentes')
            ->assertDontSee('100% Gratuito')
            ->call('setActiveSection', 'calendar')
            ->assertSee('Confirmar lista final de padrinhos');

        $cerimonialComponent = Livewire::test(CerimonialistaCalendarTab::class, ['token' => $cerimonialista->invite_token])
            ->call('selectCalendarDate', $dueDate->toDateString())
            ->assertSee('Prazo do Checklist')
            ->assertSee('Confirmar lista final de padrinhos')
            ->call('openNewCalendarEventModal', $eventDate->toDateString())
            ->set('event_title', 'Visita Técnica com Cerimonial')
            ->set('event_type', WeddingEvent::TYPE_REUNIAO)
            ->set('event_start_time', '15:00')
            ->set('event_end_time', '16:30')
            ->set('event_location', 'Salão Principal')
            ->call('saveCalendarEvent')
            ->assertHasNoErrors()
            ->assertDispatched('toast')
            ->assertSee('Visita Técnica com Cerimonial');

        $createdEvent = WeddingEvent::query()
            ->where('wedding_id', $wedding->id)
            ->where('title', 'Visita Técnica com Cerimonial')
            ->firstOrFail();

        $this->assertSame(WeddingEvent::SIDE_CERIMONIALISTA, $createdEvent->created_by_side);

        // Edit and complete via cerimonialista
        $cerimonialComponent
            ->call('openEditCalendarEventModal', $createdEvent->id)
            ->set('event_title', 'Visita Técnica Finalizada')
            ->call('saveCalendarEvent')
            ->call('toggleCalendarEventCompleted', $createdEvent->id);

        $this->assertSame('Visita Técnica Finalizada', $createdEvent->fresh()->title);
        $this->assertSame(WeddingEvent::STATUS_CONCLUIDO, $createdEvent->fresh()->status);
        $this->assertNotNull($createdEvent->fresh()->completed_at);

        // Couple immediately sees the cerimonialista event in /calendario
        $this->actingAs($couple);
        Livewire::test(CoupleCalendar::class)
            ->call('selectDate', $eventDate->toDateString())
            ->assertSee('Visita Técnica Finalizada')
            ->assertSee('Adicionado pelo Cerimonialista')
            ->assertSee('Concluído');

        // Other vendor categories NEVER access consolidated wedding calendar
        $this->get(route('vendor.wedding.access', $photographer->invite_token))
            ->assertOk()
            ->assertDontSee('Calendário do Casamento')
            ->assertDontSee('Visita Técnica Finalizada')
            ->assertDontSee('Confirmar lista final de padrinhos');

        Livewire::test(VendorWeddingAccess::class, ['token' => $photographer->invite_token])
            ->call('setActiveSection', 'calendar')
            ->assertForbidden();

        Livewire::test(CerimonialistaCalendarTab::class, ['token' => $photographer->invite_token])
            ->assertForbidden();
    }

    public function test_couple_calendar_does_not_query_vendors_when_event_modal_is_closed(): void
    {
        $couple = User::factory()->couple()->create();
        $wedding = Wedding::factory()->create(['user_id' => $couple->id]);
        WeddingVendor::factory()->count(2)->create(['wedding_id' => $wedding->id]);

        $this->actingAs($couple);
        $component = Livewire::test(CoupleCalendar::class);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $component
            ->call('nextMonth')
            ->set('typeFilter', WeddingEvent::TYPE_REUNIAO);

        $vendorQueries = array_filter(
            $queries,
            static fn (string $sql): bool => str_contains($sql, 'wedding_vendors'),
        );

        $this->assertCount(0, $vendorQueries);
    }
}
