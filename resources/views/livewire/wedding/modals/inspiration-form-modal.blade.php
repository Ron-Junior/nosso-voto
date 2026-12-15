<form wire:submit="save" class="space-y-4">
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <x-ui.input id="inspiration_pinterest_url"
                        type="url"
                        label="Link do Pin ou Pasta (Pinterest)"
                        wire:model="pinterest_url"
                        placeholder="https://br.pinterest.com/pin/123456789/" />
        </div>

        <x-ui.select id="inspiration_category"
                     label="Categoria / Especialidade"
                     wire:model="category"
                     :options="$categoryLabels" />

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
                        label="URL da Imagem de Capa (opcional)"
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

