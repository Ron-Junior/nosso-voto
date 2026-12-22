<section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-6"
         x-data="{
             regionQuery: @js($selectedRegionName),
             regionOpen: false,
             activeSlug: @entangle('cycle_region_slug'),
             init() {
                 this.$watch('activeSlug', (slug) => {
                     const found = (window.BRAZIL_SERVICE_REGIONS || []).find((r) => r.slug === slug);
                     this.regionQuery = found ? found.name : '';
                 });
             },
             filteredRegions() {
                 const list = window.BRAZIL_SERVICE_REGIONS || [];
                 const q = typeof window.normalizeRegionText === 'function'
                     ? window.normalizeRegionText(this.regionQuery)
                     : String(this.regionQuery || '').trim().toLowerCase();
                 return list.filter((r) => {
                     if (q === '') return true;
                     const nameHit = window.normalizeRegionText(r.name).includes(q);
                     const macroHit = window.normalizeRegionText(r.macro_label).includes(q);
                     const cityHit = (r.cities || []).some((c) => window.normalizeRegionText(c).includes(q));
                     return nameHit || macroHit || cityHit;
                 }).slice(0, 14);
             },
             pickRegion(region) {
                 this.regionQuery = region.name;
                 this.regionOpen = false;
                 $wire.cycle_region_slug = region.slug;
             },
             syncCycleEndDateClient() {
                 const startVal = String($wire.cycle_starts_at || '').trim();
                 if (!/^\d{4}-\d{2}-\d{2}$/.test(startVal)) return;
                 const [year, month, day] = startVal.split('-').map(Number);
                 const months = Math.max(1, parseInt($wire.cycle_duration_months || '1', 10) || 1);
                 const targetMonthIndex = (month - 1) + months;
                 const targetYear = year + Math.floor(targetMonthIndex / 12);
                 const targetMonth = (targetMonthIndex % 12) + 1;
                 const maxDay = new Date(targetYear, targetMonth, 0).getDate();
                 const clampedDay = Math.min(day, maxDay);
                 const formatted = `${String(targetYear).padStart(4, '0')}-${String(targetMonth).padStart(2, '0')}-${String(clampedDay).padStart(2, '0')}`;
                 $wire.cycle_ends_at = formatted;
                 if (this.$refs.cycleEndsAtInput) {
                     this.$refs.cycleEndsAtInput.value = formatted;
                 }
             }
         }">
    <div class="space-y-1">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                Monetização Regional
            </span>
            @if (! $showcaseHighlightsEnabled)
                <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-2.5 py-0.5 text-[11px] font-semibold text-[#C25E38]">
                    Em preparação (Oculto na Vitrine)
                </span>
            @endif
        </div>
        <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
            Gestão de Ciclos do Banner Principal (Máx. 5 Vagas)
        </h2>
        <p class="text-sm text-[#6E625F]">
            Crie ciclos por região/polo e aprove candidaturas de fornecedores que atendam a praça respeitando a trava rígida de até 5 vagas simultâneas.
        </p>
        @if (! $showcaseHighlightsEnabled)
            <p class="text-xs font-medium text-[#C25E38]">
                Os ciclos podem ser configurados previamente, mas só aparecerão na vitrine pública após liberar este recurso acima.
            </p>
        @endif
    </div>

    @error('banner_slot_limit')
        <div role="alert" class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-3 text-sm font-medium text-[#C25E38]">
            {{ $message }}
        </div>
    @enderror

    {{-- Create New Banner Cycle Form --}}
    <form wire:submit="createBannerCycle" class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-5 space-y-4">
        <h3 class="font-serif text-base font-semibold text-[#2C2523]">
            Abrir Novo Ciclo Regional
        </h3>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2">
                <x-ui.input id="cycle_title"
                            label="Título do Ciclo"
                            wire:model="cycle_title"
                            placeholder="Ex.: Ciclo Bimestral Mai-Jun • São Paulo/SP"
                            bg="bg-[#FFFFFF]" />
            </div>

            <div class="relative sm:col-span-2" @click.outside="regionOpen = false">
                <label for="cycle_region_search" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                    Região / Polo do Ciclo
                </label>
                <input id="cycle_region_search"
                       type="text"
                       autocomplete="off"
                       x-model="regionQuery"
                       @focus="regionOpen = true"
                       @input="regionOpen = true; $wire.cycle_region_slug = ''"
                       @keydown.escape="regionOpen = false"
                       placeholder="Busque por polo ou cidade (ex.: São Paulo, Campinas, Trancoso...)"
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:outline-none">

                <div x-cloak
                     x-show="regionOpen"
                     class="absolute left-0 right-0 z-20 mt-1.5 max-h-64 overflow-y-auto rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] p-1.5 shadow-lg">
                    <template x-if="filteredRegions().length === 0">
                        <p class="px-3 py-2 text-xs text-[#6E625F]">Nenhuma região encontrada.</p>
                    </template>
                    <template x-for="region in filteredRegions()" :key="region.slug">
                        <button type="button"
                                @click="pickRegion(region)"
                                class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 min-h-[44px] text-left hover:bg-[#F9EBE6]/70 cursor-pointer">
                            <span class="text-xs font-semibold text-[#2C2523]" x-text="region.name"></span>
                            <span class="text-[11px] text-[#6E625F]" x-text="region.macro_label"></span>
                        </button>
                    </template>
                </div>

                @error('cycle_region_slug')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <x-ui.input id="cycle_duration_months"
                        type="number"
                        min="1"
                        max="24"
                        label="Duração (meses)"
                        :tabular="true"
                        wire:model="cycle_duration_months"
                        @input="syncCycleEndDateClient()"
                        bg="bg-[#FFFFFF]" />

            <x-ui.input id="cycle_max_slots"
                        type="number"
                        min="1"
                        max="5"
                        label="Vagas (máx. 5)"
                        :tabular="true"
                        wire:model="cycle_max_slots"
                        bg="bg-[#FFFFFF]" />

            <x-ui.input id="cycle_price"
                        type="number"
                        step="0.01"
                        min="0"
                        label="Valor do Ciclo (R$)"
                        :tabular="true"
                        wire:model="cycle_price"
                        bg="bg-[#FFFFFF]" />

            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label for="cycle_starts_at" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                        Início
                    </label>
                    <input id="cycle_starts_at"
                           type="date"
                           wire:model="cycle_starts_at"
                           @change="syncCycleEndDateClient()"
                           class="w-full rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2.5 min-h-[44px] text-xs text-[#2C2523] focus:border-[#C25E38] focus:outline-none">
                </div>
                <div>
                    <label for="cycle_ends_at" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                        Término
                    </label>
                    <input id="cycle_ends_at"
                           x-ref="cycleEndsAtInput"
                           type="date"
                           wire:model="cycle_ends_at"
                           class="w-full rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2.5 min-h-[44px] text-xs text-[#2C2523] focus:border-[#C25E38] focus:outline-none">
                </div>
                @error('cycle_starts_at')
                    <p class="col-span-2 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
                @error('cycle_ends_at')
                    <p class="col-span-2 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <x-ui.button type="submit"
                     wire:target="createBannerCycle"
                     loading-text="Criando..."
                     class="px-6">
            Criar Ciclo do Banner
        </x-ui.button>
    </form>

    {{-- Existing Cycles & Submissions --}}
    @if ($bannerCycles->isEmpty())
        <div class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-5 text-sm text-[#6E625F]">
            Nenhum ciclo de banner cadastrado ainda. Crie um ciclo acima para receber candidaturas regionais.
        </div>
    @else
        <div class="space-y-4">
            @foreach ($bannerCycles as $cycle)
                @php
                    $activeCount = $cycle->activeSlotsCount();
                    $maxSlots = $cycle->effectiveMaxSlots();
                @endphp
                <article wire:key="admin-cycle-{{ $cycle->id }}"
                         class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-5 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-semibold tabular-nums {{ $activeCount >= $maxSlots ? 'bg-[#F9EBE6] text-[#C25E38]' : 'bg-[#EBF3F0] text-[#5A8F7B]' }}">
                                    {{ $activeCount }} / {{ $maxSlots }} vagas ativas
                                </span>
                                <span class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-medium {{ $cycle->is_active ? 'bg-[#FFFFFF] border border-[#EAE0DA] text-[#2C2523]' : 'bg-[#EAE0DA]/60 text-[#6E625F]' }}">
                                    {{ $cycle->is_active ? 'Ciclo Ativo' : 'Pausado' }}
                                </span>
                            </div>
                            <h3 class="font-serif text-lg font-semibold text-[#2C2523]">
                                {{ $cycle->title }}
                            </h3>
                            <p class="text-xs text-[#6E625F] tabular-nums">
                                {{ $cycle->regionName() }} • {{ $cycle->periodLabel() }} • {{ $cycle->duration_months }} meses • R$ {{ number_format((float) $cycle->price, 2, ',', '.') }}
                            </p>
                        </div>

                        <button type="button"
                                wire:click="toggleBannerCycleActive({{ $cycle->id }})"
                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer shrink-0">
                            {{ $cycle->is_active ? 'Pausar Ciclo' : 'Reativar Ciclo' }}
                        </button>
                    </div>

                    @if ($cycle->submissions->isEmpty())
                        <p class="text-xs text-[#6E625F]">
                            Nenhuma candidatura enviada para este ciclo até o momento.
                        </p>
                    @else
                        <div class="space-y-2.5">
                            @foreach ($cycle->submissions as $submission)
                                @php
                                    $subBadge = match ($submission->status) {
                                        \App\Models\BannerSubmission::STATUS_ACTIVE => 'bg-[#EBF3F0] text-[#5A8F7B]',
                                        \App\Models\BannerSubmission::STATUS_WAITLIST => 'bg-[#F9EBE6] text-[#C25E38]',
                                        \App\Models\BannerSubmission::STATUS_REJECTED => 'bg-[#EAE0DA]/70 text-[#6E625F]',
                                        default => 'bg-[#FFFFFF] border border-[#EAE0DA] text-[#2C2523]',
                                    };
                                @endphp
                                <div wire:key="admin-submission-{{ $submission->id }}"
                                     class="rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] p-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                                    <div class="space-y-1 min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="inline-flex items-center rounded-lg px-2.5 py-0.5 text-[11px] font-semibold {{ $subBadge }}">
                                                {{ $submissionStatusLabels[$submission->status] ?? $submission->status }}
                                                @if ($submission->isActive() && $submission->slot_number !== null)
                                                    • Vaga #{{ $submission->slot_number }}
                                                @endif
                                            </span>
                                            @if ($submission->is_fee_exempt)
                                                <span class="inline-flex items-center rounded-lg bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B]">
                                                    Isento de taxa
                                                </span>
                                            @endif
                                            @if ($submission->vendorProfile !== null)
                                                <span class="text-xs text-[#6E625F]">
                                                    Sede: {{ $submission->vendorProfile->city }} - {{ $submission->vendorProfile->state }}
                                                </span>
                                            @endif
                                        </div>
                                        <p class="font-serif text-base font-semibold text-[#2C2523]">
                                            {{ $submission->vendorProfile?->business_name ?? 'Fornecedor' }}
                                        </p>
                                        <p class="text-xs text-[#6E625F]">
                                            {{ $submission->headline }}
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                                        @if ($submission->status !== \App\Models\BannerSubmission::STATUS_ACTIVE)
                                            <button type="button"
                                                    wire:click="approveBannerSubmission({{ $submission->id }})"
                                                    class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                                                Aprovar Vaga
                                            </button>
                                        @endif

                                        @if ($submission->status !== \App\Models\BannerSubmission::STATUS_WAITLIST)
                                            <button type="button"
                                                    wire:click="waitlistBannerSubmission({{ $submission->id }})"
                                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                                                Lista de Espera
                                            </button>
                                        @endif

                                        @if ($submission->status !== \App\Models\BannerSubmission::STATUS_REJECTED)
                                            <button type="button"
                                                    wire:click="rejectBannerSubmission({{ $submission->id }})"
                                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#6E625F] hover:text-red-600 transition-colors cursor-pointer">
                                                Recusar
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </article>
            @endforeach

            @if ($bannerCycles->hasPages())
                <div class="pt-2">
                    {{ $bannerCycles->links() }}
                </div>
            @endif
        </div>
    @endif
</section>

