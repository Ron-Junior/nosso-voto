<div @keydown.escape.window="if ($wire.showProfileModal) $wire.closeProfileModal()">
    @if ($showProfileModal)
        <div x-data="{
                 citiesMap: @js($citiesByState),
                 syncCityOptions(selectEl, uf, preferredCity = '') {
                     if (!selectEl) return;
                     const normalizedUf = String(uf || '').trim().toUpperCase();
                     const cities = this.citiesMap[normalizedUf] || [];
                     const currentCity = preferredCity !== '' ? preferredCity : ($wire.city || '');
                     selectEl.innerHTML = '';
                     const placeholder = document.createElement('option');
                     placeholder.value = '';
                     placeholder.textContent = cities.length === 0 ? 'Selecione o estado primeiro' : 'Selecione a cidade';
                     selectEl.appendChild(placeholder);
                     for (const cityName of cities) {
                         const opt = document.createElement('option');
                         opt.value = cityName;
                         opt.textContent = cityName;
                         selectEl.appendChild(opt);
                     }
                     selectEl.disabled = cities.length === 0;
                     if (cities.includes(currentCity)) {
                         selectEl.value = currentCity;
                         $wire.city = currentCity;
                     } else {
                         selectEl.value = '';
                         $wire.city = '';
                     }
                 },
                 syncPrimaryCategory(checkedCategories) {
                     if (!Array.isArray(checkedCategories) || checkedCategories.length === 0) return;
                     if (!checkedCategories.includes($wire.profile_category)) {
                         $wire.profile_category = checkedCategories[0];
                     }
                 }
             }"
             @click.self="$wire.closeProfileModal()"
             class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-[#2C2523]/50 p-0 sm:p-4"
             role="dialog"
             aria-modal="true"
             aria-labelledby="vendor-profile-modal-title">
            <div class="w-full sm:max-w-2xl max-h-[90vh] overflow-y-auto rounded-t-3xl sm:rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-xl space-y-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="vendor-profile-modal-title" class="font-serif text-xl font-semibold text-[#2C2523]">
                        Perfil do Fornecedor
                    </h2>
                    <button type="button"
                            wire:click="closeProfileModal"
                            aria-label="Fechar modal"
                            class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-[#EAE0DA] text-[#6E625F] hover:text-[#2C2523] cursor-pointer">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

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

                        <div>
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

                        <div>
                            <label for="profile_whatsapp" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                WhatsApp Comercial
                            </label>
                            <input id="profile_whatsapp"
                                   type="text"
                                   wire:model="whatsapp"
                                   placeholder="(11) 99999-8888"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('whatsapp')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="profile_state" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Estado (UF)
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
                                Cidade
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

                        <div>
                            <label for="profile_instagram" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Instagram (opcional)
                            </label>
                            <input id="profile_instagram"
                                   type="text"
                                   wire:model="instagram"
                                   placeholder="@seuatelie"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('instagram')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="profile_price_from" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                                Pacotes a Partir de (R$, opcional)
                            </label>
                            <input id="profile_price_from"
                                   type="number"
                                   step="0.01"
                                   min="0"
                                   wire:model="price_from"
                                   placeholder="3500.00"
                                   class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm tabular-nums text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                            @error('price_from')
                                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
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
        </div>
    @endif
</div>

