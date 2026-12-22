<form wire:submit="save"
      x-data="{
          syncCityOptions(selectEl, uf, preferredCity = '') {
              const currentCity = preferredCity !== '' ? preferredCity : ($wire.city || '');
              $wire.city = window.syncBrazilCitySelect(selectEl, uf, currentCity, 'Selecione o estado primeiro', 'Selecione a cidade');
          }
      }"
      class="space-y-4">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-ui.input id="modal_partner_1"
                    label="Noivo(a) 1"
                    wire:model="partner_1_name" />

        <x-ui.input id="modal_partner_2"
                    label="Noivo(a) 2"
                    wire:model="partner_2_name" />

        <x-ui.input id="modal_wedding_date"
                    type="date"
                    label="Data do Casamento"
                    wire:model="wedding_date" />

        <x-ui.input id="modal_estimated_budget"
                    type="number"
                    step="0.01"
                    min="0"
                    label="Orçamento Pretendido (R$)"
                    :tabular="true"
                    wire:model="estimated_budget" />

        <div>
            <label for="modal_state" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                Estado (UF)
            </label>
            <select id="modal_state"
                    wire:model="state"
                    @change="syncCityOptions($refs.modalCitySelect, $el.value)"
                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                <option value="">Selecione o estado</option>
                @foreach ($states as $uf => $stateName)
                    <option value="{{ $uf }}">{{ $uf }} — {{ $stateName }}</option>
                @endforeach
            </select>
            @error('state')
                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="modal_city" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                Cidade
            </label>
            <select id="modal_city"
                    x-ref="modalCitySelect"
                    wire:model="city"
                    @disabled(empty($citiesForSelectedState))
                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none disabled:opacity-60 disabled:cursor-not-allowed">
                <option value="">
                    {{ empty($citiesForSelectedState) ? 'Selecione o estado primeiro' : 'Selecione a cidade' }}
                </option>
                @foreach ($citiesForSelectedState as $cityOption)
                    <option value="{{ $cityOption }}">{{ $cityOption }}</option>
                @endforeach
            </select>
            @error('city')
                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <x-ui.input id="modal_venue_name"
                label="Local / Espaço (opcional)"
                wire:model="venue_name" />

    <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-4">
        <div class="space-y-0.5">
            <h3 class="text-sm font-semibold text-[#2C2523]">Perfil para Fornecedores</h3>
            <p class="text-xs text-[#6E625F]">
                Essas informações aparecem no link enviado nas mensagens para fornecedores, sem expor seu orçamento ou contratos.
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.input id="modal_estimated_guests"
                        type="number"
                        min="1"
                        max="5000"
                        label="Estimativa de Convidados (opcional)"
                        :tabular="true"
                        placeholder="Ex.: 150"
                        wire:model="estimated_guests" />

            <div>
                <label for="modal_wedding_style" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                    Estilo do Casamento (opcional)
                </label>
                <select id="modal_wedding_style"
                        wire:model="wedding_style"
                        class="w-full rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:outline-none">
                    <option value="">Não informado</option>
                    @foreach ($styleLabels as $styleKey => $styleLabel)
                        <option value="{{ $styleKey }}">{{ $styleLabel }}</option>
                    @endforeach
                </select>
                @error('wedding_style')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div>
            <label for="modal_couple_brief" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                Apresentação / Briefing para Fornecedores (opcional)
            </label>
            <textarea id="modal_couple_brief"
                      rows="3"
                      maxlength="1000"
                      wire:model="couple_brief"
                      placeholder="Conte um pouco sobre a proposta do seu casamento, horário desejado ou clima que buscam..."
                      class="w-full rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 text-sm text-[#2C2523] focus:border-[#C25E38] focus:outline-none"></textarea>
            @error('couple_brief')
                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <label class="flex items-start gap-3 rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] p-3 min-h-[44px] cursor-pointer">
            <input type="checkbox"
                   wire:model="public_profile_enabled"
                   class="mt-0.5 h-5 w-5 rounded border-[#EAE0DA] text-[#C25E38] focus:ring-[#C25E38] shrink-0">
            <span class="space-y-0.5">
                <span class="block text-sm font-medium text-[#2C2523]">
                    Permitir que fornecedores visualizem o perfil do nosso casamento pelo link
                </span>
                <span class="block text-xs text-[#6E625F]">
                    Quando desativado, o link retorna indisponível e não é incluído nas mensagens iniciais.
                </span>
            </span>
        </label>

        @if ($currentWedding !== null && $public_profile_enabled && filled($currentWedding->slug))
            @php
                $coupleProfileUrl = route('couple.public-profile', ['slug' => $currentWedding->slug]);
            @endphp
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] p-3">
                <div class="min-w-0">
                    <span class="block text-[11px] font-semibold uppercase tracking-wider text-[#6E625F]">Link do Perfil</span>
                    <span class="block truncate font-mono text-xs text-[#C25E38]">/noivos/{{ $currentWedding->slug }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <x-ui.copy-button
                        :value="$coupleProfileUrl"
                        label="Copiar Link"
                        toast-message="Link do perfil dos noivos copiado!" />
                    <a href="{{ $coupleProfileUrl }}"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="inline-flex items-center justify-center rounded-xl border border-[#C25E38]/30 bg-[#F9EBE6] px-3.5 py-2.5 min-h-[44px] text-xs font-semibold text-[#C25E38] hover:bg-[#C25E38] hover:text-white transition-colors">
                        Pré-visualizar perfil
                    </a>
                </div>
            </div>
        @endif
    </div>

    <div class="pt-3 border-t border-[#EAE0DA] flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
        <x-ui.button type="button" variant="secondary" @click="$dispatch('close-modal')">
            Cancelar
        </x-ui.button>

        <x-ui.button type="submit" wire:target="save" loading-text="Salvando...">
            Salvar Casamento
        </x-ui.button>
    </div>
</form>

