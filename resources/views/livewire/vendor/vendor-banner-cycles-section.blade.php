<section id="banner-ciclo-regional" class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <div class="space-y-1">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                Banner Principal da Vitrine (Máx. 5 Vagas)
            </h2>
            <p class="text-sm text-[#6E625F]">
                Espaço rotativo no topo da Vitrine da sua região com limite rígido de 5 vagas por ciclo vigente.
            </p>
        </div>
        @if ($bannerProfile !== null)
            @php
                $bannerCoverageCount = count($bannerProfile->serviceRegionSlugs());
            @endphp
            <span class="inline-flex items-center self-start rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3 py-1.5 text-xs font-medium text-[#2C2523]">
                @if ($bannerProfile->serves_nationwide)
                    Cobertura: Todo o Brasil
                @else
                    Cobertura: {{ $bannerCoverageCount }} {{ $bannerCoverageCount === 1 ? 'região atendida' : 'regiões atendidas' }}
                @endif
            </span>
        @endif
    </div>

    @if ($bannerProfile === null)
        <div class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-5 text-sm text-[#6E625F]">
            Configure primeiro o seu perfil profissional (sede, regiões atendidas e áreas de atuação) para visualizar e enviar candidatura aos ciclos do Banner Principal das suas praças.
        </div>
    @elseif ($activeBannerCycles->isEmpty())
        <div class="rounded-xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-5 text-sm text-[#6E625F] space-y-1">
            <p class="font-medium text-[#2C2523]">Nenhum ciclo de banner aberto para as regiões que você atende no momento.</p>
            <p class="tabular-nums">Quando um ciclo de {{ $bannerSettings->banner_cycle_months }} meses (até {{ min((int) $bannerSettings->banner_max_slots, \App\Models\BannerCycle::HARD_MAX_SLOTS) }} vagas por R$ {{ number_format((float) $bannerSettings->banner_cycle_price, 2, ',', '.') }}) for aberto para uma das suas praças, você poderá enviar sua candidatura aqui.</p>
        </div>
    @else
        <div class="grid gap-4 lg:grid-cols-12">
            <div class="lg:col-span-5 space-y-3">
                @foreach ($activeBannerCycles as $cycle)
                    @php
                        $submission = $vendorBannerSubmissions->get($cycle->id);
                        $remainingSlots = $cycle->remainingSlotsCount();
                        $maxSlots = $cycle->effectiveMaxSlots();
                    @endphp
                    <article wire:key="vendor-cycle-{{ $cycle->id }}"
                             class="rounded-xl border p-4 space-y-2.5 {{ (int) $selected_banner_cycle_id === $cycle->id ? 'border-[#C25E38] bg-[#F9EBE6]/40' : 'border-[#EAE0DA] bg-[#FBF9F7]' }}">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <span class="inline-flex items-center rounded-full bg-[#FFFFFF] border border-[#EAE0DA] px-2 py-0.5 text-[10px] font-semibold text-[#C25E38] mb-1">
                                    {{ $cycle->regionName() }}
                                </span>
                                <h3 class="font-serif text-base font-semibold text-[#2C2523]">
                                    {{ $cycle->title }}
                                </h3>
                                <p class="text-xs text-[#6E625F] tabular-nums">
                                    {{ $cycle->periodLabel() }} • {{ $cycle->duration_months }} {{ $cycle->duration_months === 1 ? 'mês' : 'meses' }} •
                                    @if ($bannerExemption !== null)
                                        <strong class="text-[#5A8F7B]">R$ 0,00 (Isento)</strong>
                                    @else
                                        R$ {{ number_format((float) $cycle->price, 2, ',', '.') }}
                                    @endif
                                </p>
                            </div>
                            <span class="inline-flex items-center rounded-lg px-2.5 py-1 text-[11px] font-semibold tabular-nums {{ $remainingSlots > 0 ? 'bg-[#EBF3F0] text-[#5A8F7B]' : 'bg-[#F9EBE6] text-[#C25E38]' }}">
                                {{ $remainingSlots }} de {{ $maxSlots }} vagas disponíveis
                            </span>
                        </div>

                        @if ($submission !== null)
                            <div class="rounded-lg border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 text-xs flex items-center justify-between gap-2">
                                <span class="text-[#6E625F]">Sua candidatura:</span>
                                <span class="font-semibold text-[#2C2523]">
                                    {{ $submission->statusLabel() }}
                                    @if ($submission->isActive() && $submission->slot_number !== null)
                                        (Vaga #{{ $submission->slot_number }})
                                    @endif
                                </span>
                            </div>
                        @endif

                        @if ($activeBannerCycles->count() > 1)
                            <button type="button"
                                    wire:click="$set('selected_banner_cycle_id', {{ $cycle->id }})"
                                    class="w-full inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] cursor-pointer">
                                Selecionar este ciclo
                            </button>
                        @endif
                    </article>
                @endforeach
            </div>

            <form wire:submit="submitToBannerCycle" class="lg:col-span-7 rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 sm:p-5 space-y-4">
                <div class="space-y-1">
                    <h3 class="font-serif text-base font-semibold text-[#2C2523]">
                        Enviar Candidatura ao Banner Principal
                    </h3>
                    <p class="text-xs text-[#6E625F]">
                        Todos os fornecedores da região podem se candidatar. Se as 5 vagas estiverem preenchidas, sua inscrição entra automaticamente na Lista de Espera.
                    </p>
                </div>

                @error('banner_submission')
                    <div class="rounded-xl border border-[#C25E38] bg-[#F9EBE6] px-4 py-3 text-xs font-medium text-[#C25E38]">
                        {{ $message }}
                    </div>
                @enderror

                @if ($activeBannerCycles->count() > 1)
                    <x-ui.select id="selected_banner_cycle_id"
                                 label="Ciclo da Região"
                                 wire:model.live="selected_banner_cycle_id"
                                 bg="bg-[#FFFFFF]">
                        @foreach ($activeBannerCycles as $cycle)
                            <option value="{{ $cycle->id }}">
                                {{ $cycle->title }} • {{ $cycle->regionName() }} ({{ $cycle->remainingSlotsCount() }} de {{ $cycle->effectiveMaxSlots() }} vagas)
                            </option>
                        @endforeach
                    </x-ui.select>
                @endif

                <x-ui.input id="banner_headline"
                            label="Título / Chamada do Banner"
                            wire:model="banner_headline"
                            placeholder="Ex.: Condição especial para casamentos 2027 em São Paulo"
                            bg="bg-[#FFFFFF]" />

                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.input id="banner_image_url"
                                type="url"
                                label="Link da Imagem do Banner (opcional)"
                                wire:model="banner_image_url"
                                placeholder="https://..."
                                bg="bg-[#FFFFFF]" />

                    <x-ui.input id="banner_cta_link"
                                type="url"
                                label="Link de Destino (opcional)"
                                wire:model="banner_cta_link"
                                placeholder="https://instagram.com/..."
                                bg="bg-[#FFFFFF]" />
                </div>

                <x-ui.button type="submit"
                             wire:target="submitToBannerCycle"
                             loading-text="Enviando..."
                             class="w-full sm:w-auto px-6">
                    Enviar Candidatura ao Banner Principal
                </x-ui.button>
            </form>
        </div>
    @endif
</section>

