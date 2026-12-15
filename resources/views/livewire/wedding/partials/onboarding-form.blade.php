{{-- First-time Couple Onboarding --}}
<section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-2">
    <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
        {{ $user->roleLabel() }}
    </p>
    <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-[#2C2523]">
        Olá, {{ $user->name }}
    </h1>
    <p class="text-sm text-[#6E625F]">
        Configure os dados do seu casamento e o orçamento pretendido para começar a organizar contratos e fornecedores com autonomia.
    </p>
</section>

<section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm">
    <h2 class="font-serif text-xl font-semibold text-[#2C2523] mb-1">
        Cadastrar Meu Casamento
    </h2>
    <p class="text-sm text-[#6E625F] mb-6">
        Essas informações ajudam a calcular a contagem regressiva e acompanhar o orçamento em tempo real.
    </p>

    <form wire:submit="saveWedding" class="space-y-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.input id="onboard_partner_1"
                        label="Noivo(a) 1"
                        wire:model="partner_1_name"
                        placeholder="Ex.: Ana"
                        class="py-3 min-h-[48px]" />

            <x-ui.input id="onboard_partner_2"
                        label="Noivo(a) 2"
                        wire:model="partner_2_name"
                        placeholder="Ex.: Lucas"
                        class="py-3 min-h-[48px]" />

            <x-ui.input id="onboard_wedding_date"
                        type="date"
                        label="Data do Casamento"
                        wire:model="wedding_date"
                        class="py-3 min-h-[48px]" />

            <x-ui.input id="onboard_estimated_budget"
                        type="number"
                        step="0.01"
                        min="0"
                        label="Orçamento Pretendido (R$)"
                        :tabular="true"
                        wire:model="estimated_budget"
                        class="py-3 min-h-[48px]" />

            <x-ui.select id="onboard_state"
                         label="Estado (UF)"
                         wire:model="state"
                         placeholder="Selecione o estado"
                         @change="syncCityOptions($refs.onboardCitySelect, $el.value)"
                         class="py-3 min-h-[48px]">
                @foreach ($states as $uf => $stateName)
                    <option value="{{ $uf }}">{{ $uf }} — {{ $stateName }}</option>
                @endforeach
            </x-ui.select>

            <div>
                <label for="onboard_city" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                    Cidade
                </label>
                <select id="onboard_city"
                        x-ref="onboardCitySelect"
                        wire:model="city"
                        @disabled(empty($citiesForSelectedState))
                        class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none disabled:opacity-60 disabled:cursor-not-allowed">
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

            <div class="sm:col-span-2">
                <x-ui.input id="onboard_venue_name"
                            label="Local / Espaço (opcional)"
                            wire:model="venue_name"
                            placeholder="Ex.: Fazenda Vila Rica"
                            class="py-3 min-h-[48px]" />
            </div>
        </div>

        <div class="flex justify-end">
            <x-ui.button type="submit"
                         wire:target="saveWedding"
                         loading-text="Salvando..."
                         class="w-full sm:w-auto py-3 min-h-[48px]">
                Criar Planejamento do Casamento
            </x-ui.button>
        </div>
    </form>
</section>

