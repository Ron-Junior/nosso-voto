<form wire:submit="save"
      x-data="{
          get selectedCount() {
              return Array.isArray($wire.categories) ? $wire.categories.length : 0;
          }
      }"
      class="space-y-4">
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <x-ui.input id="inspiration_pinterest_url"
                        type="url"
                        label="Link do Pin ou Pasta (Pinterest)"
                        wire:model="pinterest_url"
                        placeholder="https://br.pinterest.com/pin/123456789/" />
        </div>

        <div class="sm:col-span-2 rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-3">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="space-y-0.5">
                    <span class="block text-sm font-medium text-[#2C2523]">
                        Categorias / Áreas do Casamento <span class="text-[#C25E38]">*</span>
                    </span>
                    <p class="text-xs text-[#6E625F]">
                        Marque uma ou mais áreas em que esta referência se aplica (ex.: Vestido &amp; Trajes e Buquê &amp; Flores).
                    </p>
                </div>

                <span class="inline-flex items-center rounded-lg border border-[#EAE0DA] bg-[#FFFFFF] px-2.5 py-1 text-xs font-semibold tabular-nums text-[#2C2523] shrink-0"
                      x-text="selectedCount === 0 ? 'Nenhuma selecionada' : (selectedCount === 1 ? '1 área selecionada' : `${selectedCount} áreas selecionadas`)">
                    {{ count($categories) === 0 ? 'Nenhuma selecionada' : (count($categories) === 1 ? '1 área selecionada' : count($categories).' áreas selecionadas') }}
                </span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2" role="group" aria-label="Categorias da inspiração">
                @foreach ($categoryLabels as $key => $label)
                    <label class="relative flex items-center cursor-pointer">
                        <input type="checkbox"
                               wire:model="categories"
                               value="{{ $key }}"
                               class="peer sr-only">
                        <span class="w-full inline-flex items-center gap-2 rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-xs font-medium text-[#2C2523] transition-colors peer-checked:border-[#C25E38] peer-checked:bg-[#F9EBE6] peer-checked:text-[#C25E38] peer-checked:font-semibold">
                            <span class="h-2 w-2 rounded-full bg-[#EAE0DA] peer-checked:bg-[#C25E38] shrink-0"></span>
                            <span class="leading-tight">{{ $label }}</span>
                        </span>
                    </label>
                @endforeach
            </div>

            @error('categories')
                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror
            @error('categories.*')
                <p class="text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <x-ui.select id="inspiration_type"
                     label="Tipo de Referência"
                     wire:model="type"
                     :options="$typeLabels" />

        <div class="sm:col-span-2">
            <x-ui.input id="inspiration_title"
                        label="Título da Referência (opcional)"
                        wire:model="title"
                        placeholder="Ex.: Arco floral terracota para cerimônia ao ar livre" />
        </div>

        <div class="sm:col-span-2">
            <x-ui.input id="inspiration_image_url"
                        type="url"
                        label="Link da Imagem de Capa (opcional)"
                        wire:model="image_url"
                        placeholder="https://i.pinimg.com/736x/..." />
        </div>
    </div>

    <x-ui.textarea id="inspiration_bride_notes"
                   label="Notas da Noiva para o Profissional (opcional)"
                   rows="3"
                   wire:model="bride_notes"
                   placeholder="Ex.: Quero exatamente essa paleta com flores secas e iluminação quente nas mesas..." />

    <div class="pt-3 border-t border-[#EAE0DA] flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
        <x-ui.button type="button" variant="secondary" @click="$dispatch('close-modal')">
            Cancelar
        </x-ui.button>

        <x-ui.button type="submit" wire:target="save" loading-text="Salvando...">
            {{ $inspirationId !== null ? 'Atualizar Inspiração' : 'Salvar Inspiração' }}
        </x-ui.button>
    </div>
</form>

