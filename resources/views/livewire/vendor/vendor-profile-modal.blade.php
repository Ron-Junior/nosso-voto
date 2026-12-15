<div>
    @if ($showProfileModal)
        <x-ui.modal title="Perfil do Fornecedor"
                    max-width="2xl"
                    close-action="closeProfileModal"
                    title-id="vendor-profile-modal-title">
            <div x-data="{
                     syncCityOptions(selectEl, uf, preferredCity = '') {
                         const currentCity = preferredCity !== '' ? preferredCity : ($wire.city || '');
                         $wire.city = window.syncBrazilCitySelect(selectEl, uf, currentCity, 'Selecione o estado primeiro', 'Selecione a cidade');
                     },
                     syncPrimaryCategory(checkedCategories) {
                         if (!Array.isArray(checkedCategories) || checkedCategories.length === 0) return;
                         if (!checkedCategories.includes($wire.profile_category)) {
                             $wire.profile_category = checkedCategories[0];
                         }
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
        </x-ui.modal>
    @endif
</div>

