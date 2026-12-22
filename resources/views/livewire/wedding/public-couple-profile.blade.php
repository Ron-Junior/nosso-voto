<div class="max-w-3xl mx-auto space-y-6">
    {{-- Couple Briefing Header --}}
    <header class="rounded-3xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 sm:p-10 shadow-sm text-center space-y-4">
        <span class="inline-flex items-center rounded-full bg-[#F9EBE6] px-3.5 py-1 text-xs font-semibold uppercase tracking-wider text-[#C25E38]">
            Perfil do Casamento
        </span>

        <h1 class="font-serif text-3xl sm:text-4xl lg:text-5xl font-semibold text-[#2C2523]">
            {{ $wedding->coupleTitle() }}
        </h1>

        <div class="flex flex-wrap items-center justify-center gap-2.5 text-sm text-[#6E625F]">
            @if ($wedding->wedding_date !== null)
                <span class="font-medium text-[#2C2523]">{{ $wedding->wedding_date->format('d/m/Y') }}</span>
            @else
                <span class="inline-flex items-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3 py-1 text-xs font-medium text-[#6E625F]">
                    Data a definir
                </span>
            @endif

            <span>•</span>
            <span>{{ $wedding->city }} - {{ $wedding->state }}</span>

            @if ($daysUntilWedding !== null && $daysUntilWedding >= 0)
                <span class="inline-flex items-center rounded-xl bg-[#EBF3F0] px-3 py-1 text-xs font-semibold text-[#5A8F7B] tabular-nums">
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

        @if ($regionName !== null)
            <p class="text-xs font-medium text-[#6E625F]">
                Polo regional: <strong class="text-[#C25E38]">{{ $regionName }}</strong>
            </p>
        @endif
    </header>

    {{-- Essential Event Details for Suppliers --}}
    <section class="grid gap-4 sm:grid-cols-2" aria-label="Detalhes do evento">
        <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1">
            <span class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Data do Grande Dia</span>
            <p class="font-serif text-xl font-semibold text-[#2C2523] tabular-nums">
                {{ $wedding->wedding_date?->format('d/m/Y') ?? 'Data a definir' }}
            </p>
        </article>

        <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1">
            <span class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Cidade / Região</span>
            <p class="font-serif text-xl font-semibold text-[#2C2523]">
                {{ $wedding->city }} - {{ $wedding->state }}
            </p>
            @if ($regionName !== null)
                <p class="text-xs text-[#6E625F]">{{ $regionName }}</p>
            @endif
        </article>

        @if (filled($wedding->venue_name))
            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1">
                <span class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Local / Espaço</span>
                <p class="font-serif text-xl font-semibold text-[#2C2523]">
                    {{ $wedding->venue_name }}
                </p>
            </article>
        @endif

        @if ($wedding->estimated_guests !== null)
            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1">
                <span class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Estimativa de Convidados</span>
                <p class="font-serif text-xl font-semibold text-[#2C2523] tabular-nums">
                    {{ number_format($wedding->estimated_guests, 0, ',', '.') }} {{ $wedding->estimated_guests === 1 ? 'convidado' : 'convidados' }}
                </p>
            </article>
        @endif

        @if ($styleLabel !== null)
            <article class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 shadow-sm space-y-1">
                <span class="block text-xs font-semibold uppercase tracking-wider text-[#6E625F]">Estilo do Casamento</span>
                <p class="font-serif text-xl font-semibold text-[#2C2523]">
                    {{ $styleLabel }}
                </p>
            </article>
        @endif
    </section>

    @if (filled($wedding->couple_brief))
        <section class="rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-6 shadow-sm space-y-2.5" aria-label="Sobre o casamento">
            <h2 class="font-serif text-xl font-semibold text-[#2C2523]">
                Sobre o nosso casamento
            </h2>
            <p class="text-sm leading-relaxed text-[#6E625F] whitespace-pre-line">{{ $wedding->couple_brief }}</p>
        </section>
    @endif

    <aside class="rounded-2xl border border-dashed border-[#EAE0DA] bg-[#FBF9F7] p-5 text-center space-y-2">
        <p class="text-xs leading-relaxed text-[#6E625F]">
            Este é o briefing público compartilhado pelo casal para facilitar orçamentos sob medida. Informações privadas de planejamento permanecem protegidas.
        </p>
    </aside>
</div>
