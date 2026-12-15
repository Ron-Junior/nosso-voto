<div class="space-y-8" x-data="{ activeCategory: @js($categoryFilter) }">
    @php
        $availableCategories = $this->availableCategories;
        $giftItems = $this->giftItems;
    @endphp

    {{-- Couple Celebration Header --}}
    <header class="rounded-3xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 sm:p-10 shadow-sm text-center space-y-4">
        <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-3.5 py-1 text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
            Lista de Presentes
        </span>

        <h1 class="font-serif text-3xl sm:text-4xl lg:text-5xl font-semibold text-[#2C2523]">
            {{ $wedding->coupleTitle() }}
        </h1>

        <div class="flex flex-wrap items-center justify-center gap-2.5 text-sm text-[#6E625F]">
            @if ($wedding->wedding_date !== null)
                <span>{{ $wedding->wedding_date->format('d/m/Y') }}</span>
                <span>•</span>
            @endif

            <span>{{ $wedding->city }} - {{ $wedding->state }}</span>

            @if (filled($wedding->venue_name))
                <span>•</span>
                <span>{{ $wedding->venue_name }}</span>
            @endif

            @if ($daysUntilWedding !== null && $daysUntilWedding >= 0)
                <span class="inline-flex items-center rounded-xl bg-[#EBF3F0] px-3 py-1 text-xs font-semibold text-[#5A8F7B]">
                    @if ($daysUntilWedding === 0)
                        É hoje! Grande Dia
                    @elseif ($daysUntilWedding === 1)
                        Falta 1 dia
                    @else
                        Faltam {{ $daysUntilWedding }} dias
                    @endif
                </span>
            @endif
        </div>

        <p class="max-w-2xl mx-auto text-sm sm:text-base text-[#6E625F] leading-relaxed">
            Sua presença e carinho tornam nosso grande dia ainda mais especial. Caso deseje nos presentear, escolha abaixo uma cota ou experiência e deixe sua mensagem para guardarmos com amor.
        </p>
    </header>

    {{-- Category Filter Pills --}}
    @if (count($availableCategories) > 1)
        <div class="flex flex-wrap items-center justify-center gap-2">
            <button type="button"
                    @click="activeCategory = 'all'"
                    :class="activeCategory === 'all' ? 'bg-[#C25E38] text-white font-semibold' : 'border border-[#EAE0DA] bg-[#FFFFFF] text-[#6E625F] hover:border-[#C25E38] hover:text-[#2C2523]'"
                    class="inline-flex items-center justify-center rounded-xl px-4 py-2 min-h-[44px] text-sm font-medium transition-colors cursor-pointer">
                Todos os Presentes
            </button>

            @foreach ($availableCategories as $catKey)
                <button type="button"
                        @click="activeCategory = @js($catKey)"
                        :class="activeCategory === @js($catKey) ? 'bg-[#C25E38] text-white font-semibold' : 'border border-[#EAE0DA] bg-[#FFFFFF] text-[#6E625F] hover:border-[#C25E38] hover:text-[#2C2523]'"
                        class="inline-flex items-center justify-center rounded-xl px-4 py-2 min-h-[44px] text-sm font-medium transition-colors cursor-pointer">
                    {{ $categoryLabels[$catKey] ?? 'Outros Presentes' }}
                </button>
            @endforeach
        </div>
    @endif

    {{-- Gifts Grid --}}
    @if ($giftItems->isEmpty())
        <section class="rounded-3xl border border-[#EAE0DA] bg-[#FFFFFF] p-10 text-center space-y-2 shadow-sm">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                Lista em preparação
            </h2>
            <p class="text-sm text-[#6E625F]">
                Os noivos estão finalizando os presentes desta lista. Volte em breve!
            </p>
        </section>
    @else
        <section class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($giftItems as $item)
                @php
                    $soldOut = $item->isSoldOut();
                    $remaining = $item->remainingQuotas();
                @endphp
                <article wire:key="public-gift-{{ $item->id }}"
                         x-show="activeCategory === 'all' || activeCategory === @js($item->category)"
                         class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] overflow-hidden shadow-sm flex flex-col justify-between">
                    <div>
                        @if (filled($item->image_url))
                            <div class="aspect-[16/10] w-full bg-[#FBF9F7] overflow-hidden border-b border-[#EAE0DA]">
                                <img src="{{ $item->image_url }}"
                                     alt="{{ $item->title }}"
                                     loading="lazy"
                                     class="h-full w-full object-cover">
                            </div>
                        @else
                            <div class="aspect-[16/10] w-full bg-gradient-to-br from-[#F9EBE6] via-[#FBF9F7] to-[#EBF3F0] border-b border-[#EAE0DA] flex items-center justify-center p-6">
                                <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#FFFFFF] text-[#C25E38] shadow-sm">
                                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 11.25v8.25a1.5 1.5 0 0 1-1.5 1.5H5.25a1.5 1.5 0 0 1-1.5-1.5v-8.25M12 4.875A2.625 2.625 0 1 0 9.375 7.5H12m0-2.625V7.5m0-2.625A2.625 2.625 0 1 1 14.625 7.5H12m0 0V21m-8.625-9.75h18c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125h-18c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                                    </svg>
                                </div>
                            </div>
                        @endif

                        <div class="p-5 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="inline-flex items-center rounded-lg bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-0.5 text-[11px] font-semibold text-[#6E625F]">
                                    {{ $categoryLabels[$item->category] ?? 'Outros Presentes' }}
                                </span>

                                @if ($soldOut)
                                    <span class="inline-flex items-center rounded-lg bg-[#EAE0DA]/70 px-2.5 py-0.5 text-[11px] font-semibold text-[#6E625F]">
                                        Esgotado
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-lg bg-[#EBF3F0] px-2.5 py-0.5 text-[11px] font-semibold text-[#5A8F7B] tabular-nums">
                                        {{ $remaining }} {{ $remaining === 1 ? 'cota disponível' : 'cotas disponíveis' }}
                                    </span>
                                @endif
                            </div>

                            <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                                {{ $item->title }}
                            </h2>

                            @if (filled($item->description))
                                <p class="text-sm text-[#6E625F] leading-relaxed">
                                    {{ $item->description }}
                                </p>
                            @endif
                        </div>
                    </div>

                    <div class="px-5 pb-5 pt-3 border-t border-[#EAE0DA] flex items-center justify-between gap-3">
                        <div>
                            <p class="text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">
                                Valor do presente
                            </p>
                            <p class="text-xl font-bold tabular-nums text-[#2C2523]">
                                R$ {{ number_format((float) $item->base_price, 2, ',', '.') }}
                            </p>
                        </div>

                        @if ($soldOut)
                            <button type="button"
                                    disabled
                                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-4 py-2.5 min-h-[44px] text-sm font-semibold text-[#6E625F] cursor-not-allowed">
                                Presente Esgotado
                            </button>
                        @else
                            <button type="button"
                                    @click="$dispatch('open-gift-checkout', { giftItemId: {{ $item->id }} })"
                                    class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-5 py-2.5 min-h-[44px] text-sm font-semibold text-white hover:bg-[#A84D2B] transition-colors cursor-pointer">
                                Presentear
                            </button>
                        @endif
                    </div>
                </article>
            @endforeach
        </section>
    @endif

    <livewire:gifts.gift-checkout-modal :wedding-slug="$slug" :key="'gift-checkout-modal-'.$slug" />
</div>
