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

    <div class="pt-3 border-t border-[#EAE0DA] flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
        <x-ui.button type="button" variant="secondary" @click="$dispatch('close-modal')">
            Cancelar
        </x-ui.button>

        <x-ui.button type="submit" wire:target="save" loading-text="Salvando...">
            Salvar Casamento
        </x-ui.button>
    </div>
</form>

