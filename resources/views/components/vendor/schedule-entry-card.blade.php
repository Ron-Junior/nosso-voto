@props([
    'entry',
    'statusLabels' => [],
])

@php
    $statusBadgeClasses = match ($entry->status) {
        \App\Models\WeddingVendor::STATUS_PAID => 'bg-[#EBF3F0] text-[#5A8F7B]',
        \App\Models\WeddingVendor::STATUS_CONTRACTED => 'bg-[#F9EBE6] text-[#C25E38]',
        default => 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]',
    };
    $resolvedDate = $entry->resolvedEventDate();
    $resolvedVenue = $entry->resolvedEventVenue();
    $whatsappHref = $entry->whatsappUrl();
    $phoneHref = $entry->phoneHref();
@endphp

<article {{ $attributes->merge(['class' => 'rounded-2xl border border-[#EAE0DA] bg-[#FFFFFF] p-5 space-y-4']) }}>
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div class="space-y-1.5 min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-semibold {{ $entry->isPlatformCouple() ? 'bg-[#EBF3F0] text-[#5A8F7B]' : 'bg-[#FBF9F7] border border-[#EAE0DA] text-[#6E625F]' }}">
                    {{ $entry->originLabel() }}
                </span>
                <span class="inline-flex items-center rounded-lg px-2.5 py-1 text-xs font-semibold {{ $statusBadgeClasses }}">
                    {{ $entry->statusLabel() }}
                </span>
                <span class="inline-flex items-center rounded-lg bg-[#FBF9F7] border border-[#EAE0DA] px-2.5 py-1 text-xs font-medium text-[#2C2523]">
                    {{ $entry->categoryLabel() }}
                </span>
            </div>

            <h2 class="font-serif text-lg font-semibold text-[#2C2523]">
                {{ $entry->timelineHeadline() }}
            </h2>

            <p class="text-xs text-[#6E625F] flex flex-wrap items-center gap-x-2 gap-y-1">
                <span>{{ $resolvedDate?->format('d/m/Y') ?? 'Data a definir' }}</span>
                @if (filled($resolvedVenue))
                    <span>•</span>
                    <span>{{ $resolvedVenue }}</span>
                @endif
                @if (filled($entry->contact_name) || filled($entry->contact_phone) || filled($entry->contact_email))
                    <span>•</span>
                    <span>
                        Contato:
                        @if (filled($entry->contact_name))
                            <strong class="font-medium text-[#2C2523]">{{ $entry->contact_name }}</strong>
                        @endif
                        @if (filled($entry->contact_phone))
                            <span>({{ $entry->contact_phone }})</span>
                        @endif
                        @if (filled($entry->contact_email))
                            <span>• {{ $entry->contact_email }}</span>
                        @endif
                    </span>
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if ($whatsappHref !== null)
                <a href="{{ $whatsappHref }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="inline-flex items-center justify-center rounded-xl border border-[#5A8F7B]/40 bg-[#EBF3F0] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#5A8F7B] hover:bg-[#5A8F7B] hover:text-white transition-colors">
                    WhatsApp
                </a>
            @elseif ($phoneHref !== null)
                <a href="{{ $phoneHref }}"
                   class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors">
                    Ligar
                </a>
            @endif

            @if ($entry->isPlatformCouple())
                <a href="{{ route('vendor.wedding.access', $entry->invite_token) }}"
                   wire:navigate
                   class="inline-flex items-center justify-center rounded-xl bg-[#C25E38] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-white hover:bg-[#A84D2B] transition-colors">
                    {{ $entry->isCerimonialista() ? 'Painel Consolidado' : 'Ver Casamento' }}
                </a>
            @endif
        </div>
    </div>

    {{-- Contract Financial Grid --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] p-3.5">
        <div>
            <span class="block text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">Valor Contratado</span>
            <span class="mt-0.5 block text-sm font-semibold tabular-nums text-[#2C2523]">
                R$ {{ number_format((float) $entry->contracted_amount, 2, ',', '.') }}
            </span>
        </div>

        <div>
            <span class="block text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">Valor Recebido</span>
            <span class="mt-0.5 block text-sm font-semibold tabular-nums text-[#5A8F7B]">
                R$ {{ number_format((float) $entry->paid_amount, 2, ',', '.') }}
            </span>
        </div>

        <div>
            <span class="block text-[11px] font-medium uppercase tracking-wider text-[#6E625F]">Saldo a Receber</span>
            <span class="mt-0.5 block text-sm font-semibold tabular-nums text-[#C25E38]">
                R$ {{ number_format($entry->remainingAmount(), 2, ',', '.') }}
            </span>
        </div>
    </div>

    @if (filled($entry->notes))
        <p class="text-sm text-[#6E625F] leading-relaxed">
            {{ $entry->notes }}
        </p>
    @endif

    {{-- Optional Future Link Token + Actions --}}
    <div class="pt-3 border-t border-[#EAE0DA] flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
        <div class="flex flex-col sm:flex-row sm:items-center gap-2 min-w-0 flex-1">
            <span class="text-xs font-medium text-[#6E625F] shrink-0">
                {{ $entry->isPlatformCouple() ? 'Vínculo ativo:' : 'Código de vínculo futuro:' }}
            </span>
            <code class="rounded-lg border border-[#EAE0DA] bg-[#FBF9F7] px-2.5 py-1.5 text-xs font-mono text-[#2C2523] truncate select-all">
                {{ $entry->invite_token }}
            </code>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @foreach ($statusLabels as $statusKey => $statusLabel)
                @if ($entry->status !== $statusKey)
                    <button type="button"
                            wire:click="updateScheduleStatus({{ $entry->id }}, '{{ $statusKey }}')"
                            wire:loading.attr="disabled"
                            wire:target="updateScheduleStatus({{ $entry->id }}, '{{ $statusKey }}')"
                            class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3 py-2 min-h-[44px] text-xs font-medium text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                        Marcar {{ $statusLabel }}
                    </button>
                @endif
            @endforeach

            @if (! $entry->isPlatformCouple())
                <x-ui.copy-button
                    :value="$entry->invite_token"
                    label="Copiar Código"
                    :toast-message="'Código de vínculo de '.$entry->resolvedCoupleNames().' copiado para a área de transferência.'"
                    variant="outline-terracotta" />

                <button type="button"
                        wire:click="regenerateEntryInviteToken({{ $entry->id }})"
                        wire:loading.attr="disabled"
                        wire:target="regenerateEntryInviteToken({{ $entry->id }})"
                        class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-medium text-[#6E625F] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                    Novo Código
                </button>
            @endif

            <button type="button"
                    @click="$dispatch('open-modal', { modal: 'vendor.schedule-entry', title: 'Editar Casamento na Agenda', params: { entryId: {{ $entry->id }} }, maxWidth: '2xl' })"
                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FBF9F7] px-3.5 py-2 min-h-[44px] text-xs font-semibold text-[#2C2523] hover:border-[#C25E38] hover:text-[#C25E38] transition-colors cursor-pointer">
                Editar
            </button>

            <button type="button"
                    wire:click="deleteScheduleEntry({{ $entry->id }})"
                    wire:confirm="{{ $entry->isPlatformCouple() && $entry->created_by_side === \App\Models\WeddingVendor::SIDE_COUPLE ? 'Desvincular este casamento da sua agenda? Os dados do casal serão mantidos.' : 'Tem certeza que deseja excluir este casamento da sua agenda?' }}"
                    wire:loading.attr="disabled"
                    wire:target="deleteScheduleEntry({{ $entry->id }})"
                    class="inline-flex items-center justify-center rounded-xl border border-[#EAE0DA] bg-[#FFFFFF] px-3.5 py-2 min-h-[44px] text-xs font-medium text-red-700 hover:bg-red-50 hover:border-red-300 transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-wait">
                {{ $entry->isPlatformCouple() && $entry->created_by_side === \App\Models\WeddingVendor::SIDE_COUPLE ? 'Desvincular' : 'Excluir' }}
            </button>
        </div>
    </div>
</article>

