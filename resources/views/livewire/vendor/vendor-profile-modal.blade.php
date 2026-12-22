<div>
    @if ($showProfileModal)
        <x-ui.modal title="Perfil do Fornecedor"
                    max-width="2xl"
                    close-action="closeProfileModal"
                    title-id="vendor-profile-modal-title">
            <div x-data="{
                     regionSearch: '',
                     regionDropdownOpen: false,
                     syncCityOptions(selectEl, uf, preferredCity = '') {
                         const currentCity = preferredCity !== '' ? preferredCity : ($wire.city || '');
                         $wire.city = window.syncBrazilCitySelect(selectEl, uf, currentCity, 'Selecione o estado primeiro', 'Selecione a cidade');
                     },
                     syncPrimaryCategory(checkedCategories) {
                         if (!Array.isArray(checkedCategories) || checkedCategories.length === 0) return;
                         if (!checkedCategories.includes($wire.profile_category)) {
                             $wire.profile_category = checkedCategories[0];
                         }
                     },
                     filteredRegions() {
                         const list = window.BRAZIL_SERVICE_REGIONS || [];
                         const selected = Array.isArray($wire.service_regions) ? $wire.service_regions : [];
                         const q = typeof window.normalizeRegionText === 'function'
                             ? window.normalizeRegionText(this.regionSearch)
                             : String(this.regionSearch || '').trim().toLowerCase();

                         return list.filter((region) => {
                             if (selected.includes(region.slug)) return false;
                             if (q === '') return true;
                             const normName = window.normalizeRegionText(region.name);
                             const normMacro = window.normalizeRegionText(region.macro_label);
                             const cityMatch = (region.cities || []).some((c) => window.normalizeRegionText(c).includes(q));
                             return normName.includes(q) || normMacro.includes(q) || cityMatch;
                         }).slice(0, 12);
                     },
                     addRegion(slug) {
                         $wire.addServiceRegion(slug);
                         this.regionSearch = '';
                         this.regionDropdownOpen = false;
                     }
                 }">
                <form wire:submit="saveVendorProfile" class="space-y-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="profile_business_name" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Nome Comercial / Fantasia
                            </label>
                            <input id="profile_business_name"
                                   type="text"
                                   wire:model="business_name"
                                   placeholder="Ex.: Ateliê Luz & Arte Fotografia"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('business_name')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2 rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-3">
                            <div class="space-y-0.5">
                                <span class="block text-sm font-medium text-[#2C2523]">
                                    Áreas de Atuação na Vitrine <span class="text-[#C25E38]">*</span>
                                </span>
                                <p class="text-xs text-[#6E625F]">
                                    Marque uma ou mais áreas em que você atua (ex.: Maquiagem e Penteado).
                                </p>
                            </div>

                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2" role="group" aria-label="Áreas de atuação">
                                @foreach ($categoryLabels as $key => $label)
                                    <label class="relative flex items-center cursor-pointer">
                                        <input type="checkbox"
                                               wire:model="profile_categories"
                                               @change="syncPrimaryCategory($wire.profile_categories)"
                                               value="{{ $key }}"
                                               class="peer sr-only">
                                        <span class="w-full inline-flex items-center gap-2 rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-xs font-medium text-[#2C2523] transition-colors peer-checked:border-[#C25E38] peer-checked:bg-[#F9EBE6] peer-checked:text-[#C25E38] peer-checked:font-semibold">
                                            <span class="h-2 w-2 rounded-full bg-[#EAE0DA] peer-checked:bg-[#C25E38] shrink-0"></span>
                                            <span class="truncate">{{ $label }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>

                            @error('profile_categories')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                            @error('profile_categories.*')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label for="profile_category" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Área Principal (Destaque)
                            </label>
                            <select id="profile_category"
                                    wire:model="profile_category"
                                    class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                                @foreach ($categoryLabels as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('profile_category')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2 grid gap-4 sm:grid-cols-2 pt-2 border-t border-[#EAE0DA]">
                            <div class="sm:col-span-2 space-y-0.5">
                                <span class="block text-sm font-medium text-[#2C2523]">
                                    Cidade-base (Sede)
                                </span>
                                <p class="text-xs text-[#6E625F]">
                                    Exibida aos casais para transparência sobre deslocamento e logística.
                                </p>
                            </div>

                            <div>
                                <label for="profile_state" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                    Estado da Sede (UF)
                                </label>
                                <select id="profile_state"
                                        wire:model="state"
                                        @change="syncCityOptions($refs.profileCitySelect, $el.value)"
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
                                <label for="profile_city" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                    Cidade-base (Sede)
                                </label>
                                <select id="profile_city"
                                        x-ref="profileCitySelect"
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

                        {{-- Cobertura Multi-Região + Destination Wedding --}}
                        <div class="sm:col-span-2 rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-3">
                            <div class="space-y-0.5">
                                <span class="block text-sm font-medium text-[#2C2523]">
                                    Regiões onde você atende <span class="text-[#C25E38]">*</span>
                                </span>
                                <p class="text-xs text-[#6E625F]">
                                    Adicione todos os polos em que você aceita contratos (mesmo fora da sua cidade-sede).
                                </p>
                            </div>

                            @if (count($selectedRegionLabels) > 0)
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($selectedRegionLabels as $regSlug => $regName)
                                        <span wire:key="selected-region-chip-{{ $regSlug }}"
                                              class="inline-flex items-center gap-1.5 rounded-xl border border-[#C25E38]/30 bg-[#F9EBE6] pl-3 pr-1 py-1 min-h-[44px] text-xs font-semibold text-[#C25E38]">
                                            <span>{{ $regName }}</span>
                                            <button type="button"
                                                    wire:click="removeServiceRegion('{{ $regSlug }}')"
                                                    aria-label="Remover {{ $regName }}"
                                                    class="inline-flex min-h-[36px] min-w-[36px] items-center justify-center rounded-lg hover:bg-[#C25E38] hover:text-white transition-colors cursor-pointer">
                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                                </svg>
                                            </button>
                                        </span>
                                    @endforeach
                                </div>
                            @endif

                            <div class="relative" @click.outside="regionDropdownOpen = false">
                                <input type="text"
                                       x-model="regionSearch"
                                       @focus="regionDropdownOpen = true"
                                       @input="regionDropdownOpen = true"
                                       @keydown.escape="regionDropdownOpen = false"
                                       placeholder="Buscar região ou cidade para adicionar (ex.: Campinas, Valinhos, Trancoso...)"
                                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:outline-none">

                                <div x-cloak
                                     x-show="regionDropdownOpen"
                                     class="absolute left-0 right-0 z-20 mt-1.5 max-h-56 overflow-y-auto rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] p-1.5 shadow-lg">
                                    <template x-if="filteredRegions().length === 0">
                                        <p class="px-3 py-2 text-xs text-[#6E625F]">Nenhuma região disponível para este filtro.</p>
                                    </template>
                                    <template x-for="region in filteredRegions()" :key="region.slug">
                                        <button type="button"
                                                @click="addRegion(region.slug)"
                                                class="w-full flex items-center justify-between gap-2 rounded-lg px-3 py-2 min-h-[44px] text-left hover:bg-[#F9EBE6]/70 cursor-pointer">
                                            <div class="min-w-0">
                                                <p class="text-xs font-semibold text-[#2C2523] truncate" x-text="region.name"></p>
                                                <p class="text-[11px] text-[#6E625F] truncate" x-text="region.macro_label"></p>
                                            </div>
                                            <span class="shrink-0 text-[11px] font-semibold text-[#C25E38]">+ Adicionar</span>
                                        </button>
                                    </template>
                                </div>
                            </div>

                            <label class="flex items-start gap-3 rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] p-3 min-h-[44px] cursor-pointer">
                                <input type="checkbox"
                                       wire:model="serves_nationwide"
                                       class="mt-0.5 h-5 w-5 rounded border-[#EAE0DA] text-[#C25E38] focus:ring-[#C25E38] shrink-0">
                                <span class="space-y-0.5">
                                    <span class="block text-sm font-medium text-[#2C2523]">
                                        Atendo em todo o Brasil (Destination Wedding)
                                    </span>
                                    <span class="block text-xs text-[#6E625F]">
                                        Seu perfil aparece na base da Vitrine de outras regiões quando não estiver listado explicitamente nela.
                                    </span>
                                </span>
                            </label>

                            @error('service_regions')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                            @error('service_regions.*')
                                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Canais de Contato na Vitrine (Sem Preço) --}}
                        <div class="sm:col-span-2 rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-4"
                             x-data="{
                                 hasOfficialIg: @js($officialInstagramHandle !== null),
                                 bothChannelsFilled() {
                                     const wa = String($wire.whatsapp || '').replace(/\D+/g, '');
                                     const ig = String($wire.instagram || '').trim();
                                     return wa.length >= 10 && (ig !== '' || this.hasOfficialIg);
                                 }
                             }">
                            <div class="space-y-0.5">
                                <span class="block text-sm font-medium text-[#2C2523]">
                                    Canais de Contato na Vitrine <span class="text-[#C25E38]">*</span>
                                </span>
                                <p class="text-xs text-[#6E625F]">
                                    Informe pelo menos um canal (WhatsApp ou Instagram). Não exibimos preços na Vitrine — o foco é gerar conversa direta com os noivos.
                                </p>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="profile_whatsapp" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                        WhatsApp Comercial
                                    </label>
                                    <input id="profile_whatsapp"
                                           type="text"
                                           wire:model="whatsapp"
                                           placeholder="(11) 99999-8888"
                                           class="w-full rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:outline-none">
                                    @error('whatsapp')
                                        <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <label for="profile_instagram" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                        Instagram
                                    </label>
                                    <input id="profile_instagram"
                                           type="text"
                                           wire:model="instagram"
                                           placeholder="@seuatelie"
                                           class="w-full rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:outline-none">
                                    @if ($officialInstagramHandle !== null)
                                        <p class="mt-1 text-xs text-[#5A8F7B]">
                                            Conta verificada via OAuth: <strong>{{ $officialInstagramHandle }}</strong> (prioridade na Vitrine).
                                        </p>
                                    @endif
                                    @error('instagram')
                                        <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>

                            <div x-cloak x-show="bothChannelsFilled()" class="space-y-2 pt-2 border-t border-[#EAE0DA]">
                                <span class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F]">
                                    Canal Preferido (Botão Principal na Vitrine)
                                </span>
                                <div class="grid grid-cols-2 gap-2.5" role="radiogroup" aria-label="Canal preferido de contato">
                                    <label class="relative flex cursor-pointer">
                                        <input type="radio"
                                               wire:model="preferred_contact_channel"
                                               value="whatsapp"
                                               class="peer sr-only">
                                        <span class="w-full inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] transition-colors peer-checked:border-[#C25E38] peer-checked:bg-[#F9EBE6] peer-checked:text-[#C25E38] peer-checked:font-semibold">
                                            WhatsApp
                                        </span>
                                    </label>

                                    <label class="relative flex cursor-pointer">
                                        <input type="radio"
                                               wire:model="preferred_contact_channel"
                                               value="instagram"
                                               class="peer sr-only">
                                        <span class="w-full inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-4 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] transition-colors peer-checked:border-[#C25E38] peer-checked:bg-[#F9EBE6] peer-checked:text-[#C25E38] peer-checked:font-semibold">
                                            Instagram Direct
                                        </span>
                                    </label>
                                </div>
                                @error('preferred_contact_channel')
                                    <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="profile_cover_image_url" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                URL da Imagem de Capa (opcional)
                            </label>
                            <input id="profile_cover_image_url"
                                   type="url"
                                   wire:model="cover_image_url"
                                   placeholder="https://..."
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('cover_image_url')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label for="profile_description" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Apresentação do Serviço (opcional)
                            </label>
                            <textarea id="profile_description"
                                      rows="3"
                                      wire:model="description"
                                      placeholder="Descreva seu estilo de atendimento, diferenciais e região de atuação..."
                                      class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none"></textarea>
                            @error('description')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5 pt-2">
                        <button type="button"
                                wire:click="closeProfileModal"
                                class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-5 py-2.5 min-h-[44px] text-sm font-medium text-[#2C2523] cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit"
                                wire:loading.attr="disabled"
                                wire:target="saveVendorProfile"
                                class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-6 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                            <span wire:loading.remove wire:target="saveVendorProfile">Salvar Perfil</span>
                            <span wire:loading wire:target="saveVendorProfile">Salvando...</span>
                        </button>
                    </div>
                </form>
            </div>
        </x-ui.modal>
    @endif
</div>
