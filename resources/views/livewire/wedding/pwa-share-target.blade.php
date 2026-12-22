<div class="max-w-xl mx-auto space-y-6">
    <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-5">
        <div class="space-y-1.5">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
                Atalho no Celular
            </p>
            <h1 class="font-serif text-2xl font-semibold text-[#2C2523]">
                Salvar Inspiração pelo Celular
            </h1>
            <p class="text-sm text-[#6E625F]">
                Confira o link do Pinterest, marque uma ou mais áreas do casamento e salve no seu mural de inspirações.
            </p>
        </div>

        @if (filled($text) || filled($url))
            <div class="rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3.5 space-y-1">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-[#6E625F]">
                    Dados recebidos do compartilhamento
                </p>
                @if (filled($title))
                    <p class="text-xs font-medium text-[#2C2523]">{{ $title }}</p>
                @endif
                @if (filled($text))
                    <p class="text-xs text-[#6E625F] break-words">{{ $text }}</p>
                @endif
            </div>
        @endif

        @if (filled($image_url))
            <div class="overflow-hidden rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7]">
                <img src="{{ $image_url }}"
                     alt="{{ filled($title) ? $title : 'Prévia do Pin' }}"
                     referrerpolicy="no-referrer"
                     class="max-h-64 w-full object-cover">
            </div>
        @endif

        <form wire:submit="saveInspiration"
              x-data="{
                  get selectedCount() {
                      return Array.isArray($wire.categories) ? $wire.categories.length : 0;
                  }
              }"
              class="pt-4 border-t border-[#EAE0DA] space-y-4">
            <div class="rounded-2xl border border-[#EAE0DA] bg-[#FBF9F7] p-4 space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="space-y-0.5">
                        <span class="block text-sm font-medium text-[#2C2523]">
                            Categorias / Áreas do Casamento <span class="text-[#C25E38]">*</span>
                        </span>
                        <p class="text-xs text-[#6E625F]">
                            Selecione uma ou mais áreas para salvar esta referência sem duplicar.
                        </p>
                    </div>

                    <span class="inline-flex items-center rounded-lg border border-[#EAE0DA] bg-[#FFFFFF] px-2.5 py-1 text-xs font-semibold tabular-nums text-[#2C2523] shrink-0"
                          x-text="selectedCount === 0 ? 'Nenhuma selecionada' : (selectedCount === 1 ? '1 área selecionada' : `${selectedCount} áreas selecionadas`)">
                        {{ count($categories) === 0 ? 'Nenhuma selecionada' : (count($categories) === 1 ? '1 área selecionada' : count($categories).' áreas selecionadas') }}
                    </span>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2" role="group" aria-label="Categorias da inspiração">
                    @foreach ($categoryLabels as $catKey => $catLabel)
                        <label class="relative flex items-center cursor-pointer">
                            <input type="checkbox"
                                   wire:model="categories"
                                   value="{{ $catKey }}"
                                   class="peer sr-only">
                            <span class="w-full inline-flex items-center gap-2 rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2.5 min-h-[44px] text-xs font-medium text-[#2C2523] transition-colors peer-checked:border-[#C25E38] peer-checked:bg-[#F9EBE6] peer-checked:text-[#C25E38] peer-checked:font-semibold">
                                <span class="h-2 w-2 rounded-full bg-[#EAE0DA] peer-checked:bg-[#C25E38] shrink-0"></span>
                                <span class="leading-tight">{{ $catLabel }}</span>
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

            <div>
                <label for="pwa_pinterest_url" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                    Link Extraído do Pinterest
                </label>
                <input id="pwa_pinterest_url"
                       type="url"
                       wire:model.live.debounce.400ms="pinterest_url"
                       @input="
                           try {
                               const val = ($el.value || '').trim();
                               if (val) {
                                   const u = new URL(val);
                                   const host = u.hostname.toLowerCase();
                                   const path = u.pathname.replace(/^\/+|\/+$/g, '');
                                   if (host.includes('pin.it')) {
                                       $wire.type = 'pin';
                                   } else if (host.includes('pinterest.') && !/(^|\/)pin(\/|$)/i.test(path) && path.includes('/')) {
                                       $wire.type = 'board';
                                   } else {
                                       $wire.type = 'pin';
                                   }
                               }
                           } catch (e) {}
                       "
                       placeholder="https://br.pinterest.com/pin/..."
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                @error('pinterest_url')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="pwa_type" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                    Tipo
                </label>
                <select id="pwa_type"
                        wire:model="type"
                        class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                    @foreach ($typeLabels as $typeKey => $typeLabel)
                        <option value="{{ $typeKey }}">{{ $typeLabel }}</option>
                    @endforeach
                </select>
                @error('type')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="pwa_title" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                    Título (opcional)
                </label>
                <input id="pwa_title"
                       type="text"
                       wire:model="title"
                       placeholder="Ex.: Penteado semi-preso com flores"
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                @error('title')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="pwa_image_url" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                    Link da Imagem de Capa (opcional — carregada automaticamente)
                </label>
                <input id="pwa_image_url"
                       type="url"
                       wire:model="image_url"
                       placeholder="https://i.pinimg.com/736x/..."
                       class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-3 min-h-[48px] text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none">
                @error('image_url')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="pwa_bride_notes" class="block text-sm font-medium text-[#2C2523] mb-1.5">
                    Observação para o profissional (opcional)
                </label>
                <textarea id="pwa_bride_notes"
                          rows="2"
                          wire:model="bride_notes"
                          placeholder="Anote detalhes importantes sobre esta inspiração..."
                          class="w-full rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 text-sm text-[#2C2523] focus:border-[#C25E38] focus:bg-[#FFFFFF] focus:outline-none"></textarea>
                @error('bride_notes')
                    <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col sm:flex-row gap-2.5 pt-2">
                <button type="submit"
                        wire:loading.attr="disabled"
                        wire:target="quickSave,saveInspiration"
                        class="flex-1 inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-3 min-h-[48px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                    <span wire:loading.remove wire:target="saveInspiration"
                          x-text="selectedCount > 1 ? `Salvar em ${selectedCount} áreas` : 'Salvar Inspiração'">
                        {{ count($categories) > 1 ? 'Salvar em '.count($categories).' áreas' : 'Salvar Inspiração' }}
                    </span>
                    <span wire:loading wire:target="saveInspiration">Salvando...</span>
                </button>

                <a href="{{ route('inspirations.index') }}"
                   wire:navigate
                   class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-5 py-3 min-h-[48px] text-sm font-medium text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                    Ver Inspirações
                </a>
            </div>
        </form>

        @if ($savedInspiration !== null)
            <div class="rounded-xl border border-[#5A8F7B]/40 bg-[#EBF3F0] p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    @if (filled($savedInspiration->image_url))
                        <img src="{{ $savedInspiration->image_url }}"
                             alt="{{ $savedInspiration->title }}"
                             referrerpolicy="no-referrer"
                             class="h-12 w-12 rounded-xl object-cover border border-[#5A8F7B]/30 shrink-0">
                    @else
                        <div class="flex h-12 w-12 items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#F9EBE6] text-[#C25E38] shrink-0" aria-hidden="true">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                            </svg>
                        </div>
                    @endif
                    <div class="space-y-0.5 min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider text-[#5A8F7B]">
                            Última inspiração salva • {{ $savedInspiration->categoriesSummaryLabel() }}
                        </p>
                        <p class="text-sm font-semibold text-[#2C2523] truncate">
                            {{ $savedInspiration->title }}
                        </p>
                        @if (blank($savedInspiration->image_url))
                            <p class="text-[11px] font-medium text-[#6E625F]">Capa sendo carregada...</p>
                        @endif
                    </div>
                </div>

                <a href="{{ route('inspirations.index') }}"
                   wire:navigate
                   class="inline-flex items-center justify-center rounded-xl bg-[#5A8F7B] px-4 py-2 min-h-[44px] text-xs font-semibold text-white shrink-0">
                    Abrir Inspirações
                </a>
            </div>
        @endif
    </section>
</div>

