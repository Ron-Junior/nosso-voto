<?php

namespace Database\Seeders;

use App\Models\GiftItem;
use App\Models\GiftPurchase;
use App\Models\PinterestInspiration;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\WalletWithdrawal;
use App\Models\Wedding;
use App\Models\WeddingChecklistItem;
use App\Models\WeddingEvent;
use App\Models\WeddingVendor;
use App\Services\GiftWalletService;
use App\Services\Payments\InstallmentCalculator;
use App\Services\WeddingChecklistService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class CoupleSeeder extends Seeder
{
    /**
     * Seed curated couples, vendor links, checklist progress, events, inspirations, gifts, and wallet activity.
     */
    public function run(): void
    {
        $settings = PlatformSetting::current();
        $checklistService = app(WeddingChecklistService::class);
        $giftWalletService = app(GiftWalletService::class);

        $profilesBySlug = VendorProfile::query()->get()->keyBy('slug');

        foreach ($this->couplesCatalog() as $coupleData) {
            $user = User::query()->firstOrCreate(
                ['email' => $coupleData['email']],
                [
                    'name' => $coupleData['user_name'],
                    'password' => 'password',
                    'role' => User::ROLE_COUPLE,
                    'city' => $coupleData['city'],
                    'state' => $coupleData['state'],
                    'email_verified_at' => now(),
                ],
            );

            $wedding = Wedding::query()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'slug' => $coupleData['slug'],
                    'partner_1_name' => $coupleData['partner_1_name'],
                    'partner_2_name' => $coupleData['partner_2_name'],
                    'wedding_date' => $coupleData['wedding_date'],
                    'city' => $coupleData['city'],
                    'state' => $coupleData['state'],
                    'venue_name' => $coupleData['venue_name'],
                    'estimated_budget' => $coupleData['estimated_budget'],
                    'gift_fee_mode' => Wedding::GIFT_FEE_MODE_ABSORB,
                    'gift_fee_acknowledged_at' => $coupleData['gift_fee_acknowledged_at'],
                    'pix_key_type' => $coupleData['pix_key_type'],
                    'pix_key' => $coupleData['pix_key'],
                ],
            );

            $dirtyWeddingUpdates = [];

            if ($wedding->gift_fee_acknowledged_at === null && $coupleData['gift_fee_acknowledged_at'] !== null) {
                $dirtyWeddingUpdates['gift_fee_mode'] = Wedding::GIFT_FEE_MODE_ABSORB;
                $dirtyWeddingUpdates['gift_fee_acknowledged_at'] = $coupleData['gift_fee_acknowledged_at'];
            }

            if ($wedding->pix_key === null && $coupleData['pix_key'] !== null) {
                $dirtyWeddingUpdates['pix_key_type'] = $coupleData['pix_key_type'];
                $dirtyWeddingUpdates['pix_key'] = $coupleData['pix_key'];
            }

            if ($dirtyWeddingUpdates !== []) {
                $wedding->forceFill($dirtyWeddingUpdates)->save();
            }

            $vendorsByName = $this->seedVendors($wedding, $coupleData['vendors'], $profilesBySlug);
            $this->seedChecklist($wedding, $coupleData['checklist_progress'], $checklistService);
            $this->seedEvents($wedding, $coupleData['events'], $vendorsByName);
            $this->seedInspirations($wedding, $coupleData['inspirations']);
            $giftsByTitle = $this->seedGiftItems($wedding, $coupleData['gifts']);
            $this->seedGiftPurchases($wedding, $coupleData['purchases'], $giftsByTitle, $giftWalletService, $settings);
            $this->seedWithdrawals($wedding->fresh(), $coupleData['withdrawals'], $giftWalletService);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $vendorsData
     * @param  Collection<string, VendorProfile>  $profilesBySlug
     * @return array<string, WeddingVendor>
     */
    private function seedVendors(Wedding $wedding, array $vendorsData, $profilesBySlug): array
    {
        $vendorsByName = [];

        foreach ($vendorsData as $vendorData) {
            $profile = isset($vendorData['profile_slug'])
                ? $profilesBySlug->get($vendorData['profile_slug'])
                : null;

            $vendor = WeddingVendor::query()->firstOrCreate(
                [
                    'wedding_id' => $wedding->id,
                    'vendor_name' => $vendorData['vendor_name'],
                ],
                [
                    'vendor_profile_id' => $profile?->id,
                    'created_by_side' => WeddingVendor::SIDE_COUPLE,
                    'couple_names' => $wedding->coupleTitle(),
                    'event_date' => $wedding->wedding_date,
                    'event_city' => trim("{$wedding->city} - {$wedding->state}"),
                    'event_venue' => $wedding->venue_name,
                    'category' => $vendorData['category'],
                    'contact_name' => $vendorData['contact_name'],
                    'contact_phone' => $vendorData['contact_phone'],
                    'contact_email' => $vendorData['contact_email'],
                    'estimated_amount' => $vendorData['estimated_amount'],
                    'contracted_amount' => $vendorData['contracted_amount'],
                    'paid_amount' => $vendorData['paid_amount'],
                    'status' => $vendorData['status'],
                    'notes' => $vendorData['notes'],
                    'invite_token' => WeddingVendor::generateUniqueInviteToken(),
                    'is_pinterest_authorized' => $vendorData['is_pinterest_authorized'] ?? true,
                    'has_paid_pinterest_unlock' => $vendorData['has_paid_pinterest_unlock'] ?? false,
                ],
            );

            $vendorsByName[$vendorData['vendor_name']] = $vendor;
        }

        return $vendorsByName;
    }

    /**
     * @param  array{mode: string}  $progressConfig
     */
    private function seedChecklist(Wedding $wedding, array $progressConfig, WeddingChecklistService $checklistService): void
    {
        $checklistService->seedDefaultSuggestions($wedding);

        $hasExistingGeneralProgress = $wedding->checklistItems()
            ->where('task_type', WeddingChecklistItem::TASK_TYPE_GENERAL)
            ->where('status', '!=', WeddingChecklistItem::STATUS_PENDENTE)
            ->exists();

        if ($hasExistingGeneralProgress) {
            return;
        }

        $generalItems = $wedding->checklistItems()
            ->where('task_type', WeddingChecklistItem::TASK_TYPE_GENERAL)
            ->orderBy('display_order')
            ->get();

        $mode = $progressConfig['mode'];

        if ($mode === 'early') {
            $firstTwo = $generalItems->take(2);
            foreach ($firstTwo as $item) {
                $checklistService->applyStatusTransition($item, WeddingChecklistItem::STATUS_CONCLUIDO);
            }

            return;
        }

        if ($mode === 'advanced') {
            $targetCount = (int) floor($generalItems->count() * 0.7);
            foreach ($generalItems->take($targetCount) as $item) {
                $checklistService->applyStatusTransition($item, WeddingChecklistItem::STATUS_CONCLUIDO);
            }

            $nextQuantityItem = $generalItems->skip($targetCount)->first(
                fn (WeddingChecklistItem $item): bool => $item->quantity_needed > 1,
            );

            if ($nextQuantityItem !== null) {
                $checklistService->updateQuantity(
                    $nextQuantityItem,
                    max(1, (int) floor($nextQuantityItem->quantity_needed / 2)),
                );
            }

            return;
        }

        if ($mode === 'moderate') {
            foreach ($generalItems->take(5) as $item) {
                $checklistService->applyStatusTransition($item, WeddingChecklistItem::STATUS_CONCLUIDO);
            }

            $inProgressItem = $generalItems->skip(5)->first();
            if ($inProgressItem !== null) {
                $checklistService->applyStatusTransition($inProgressItem, WeddingChecklistItem::STATUS_EM_ANDAMENTO);
            }

            return;
        }

        // Default 'balanced' progress (Ana & Lucas)
        foreach ($generalItems->where('timeline_phase', WeddingChecklistItem::PHASE_12_MESES) as $item) {
            $checklistService->applyStatusTransition($item, WeddingChecklistItem::STATUS_CONCLUIDO);
        }

        foreach ($generalItems->where('timeline_phase', WeddingChecklistItem::PHASE_9_MESES)->take(2) as $item) {
            $checklistService->applyStatusTransition($item, WeddingChecklistItem::STATUS_CONCLUIDO);
        }

        $quantityItem = $generalItems->first(
            fn (WeddingChecklistItem $item): bool => $item->quantity_needed > 1 && $item->status === WeddingChecklistItem::STATUS_PENDENTE,
        );

        if ($quantityItem !== null) {
            $checklistService->updateQuantity(
                $quantityItem,
                max(1, (int) floor($quantityItem->quantity_needed / 2)),
            );
        }

        $singleInProgress = $generalItems->first(
            fn (WeddingChecklistItem $item): bool => $item->quantity_needed === 1 && $item->status === WeddingChecklistItem::STATUS_PENDENTE,
        );

        if ($singleInProgress !== null) {
            $checklistService->applyStatusTransition($singleInProgress, WeddingChecklistItem::STATUS_EM_ANDAMENTO);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $eventsData
     * @param  array<string, WeddingVendor>  $vendorsByName
     */
    private function seedEvents(Wedding $wedding, array $eventsData, array $vendorsByName): void
    {
        foreach ($eventsData as $eventData) {
            $vendor = isset($eventData['vendor_name'])
                ? ($vendorsByName[$eventData['vendor_name']] ?? null)
                : null;

            WeddingEvent::query()->firstOrCreate(
                [
                    'wedding_id' => $wedding->id,
                    'title' => $eventData['title'],
                ],
                [
                    'wedding_vendor_id' => $vendor?->id,
                    'event_type' => $eventData['event_type'],
                    'event_date' => $eventData['event_date'],
                    'start_time' => $eventData['start_time'],
                    'end_time' => $eventData['end_time'],
                    'location' => $eventData['location'],
                    'assigned_to' => $eventData['assigned_to'],
                    'status' => $eventData['status'],
                    'notes' => $eventData['notes'],
                    'created_by_side' => $eventData['created_by_side'] ?? WeddingEvent::SIDE_COUPLE,
                    'completed_at' => $eventData['status'] === WeddingEvent::STATUS_CONCLUIDO
                        ? now()->subDays(3)
                        : null,
                ],
            );
        }
    }

    /**
     * @param  list<array<string, mixed>>  $inspirationsData
     */
    private function seedInspirations(Wedding $wedding, array $inspirationsData): void
    {
        foreach ($inspirationsData as $inspirationData) {
            PinterestInspiration::query()->firstOrCreate(
                [
                    'wedding_id' => $wedding->id,
                    'pinterest_url' => $inspirationData['pinterest_url'],
                ],
                $inspirationData,
            );
        }
    }

    /**
     * @param  list<array<string, mixed>>  $giftsData
     * @return array<string, GiftItem>
     */
    private function seedGiftItems(Wedding $wedding, array $giftsData): array
    {
        $giftsByTitle = [];

        foreach ($giftsData as $giftData) {
            $item = GiftItem::query()->firstOrCreate(
                [
                    'wedding_id' => $wedding->id,
                    'title' => $giftData['title'],
                ],
                [
                    'description' => $giftData['description'],
                    'category' => $giftData['category'],
                    'image_url' => $giftData['image_url'] ?? null,
                    'base_price' => $giftData['base_price'],
                    'quota_total' => $giftData['quota_total'],
                    'quota_sold' => 0,
                    'is_active' => $giftData['is_active'],
                ],
            );

            $giftsByTitle[$giftData['title']] = $item;
        }

        return $giftsByTitle;
    }

    /**
     * @param  list<array<string, mixed>>  $purchasesData
     * @param  array<string, GiftItem>  $giftsByTitle
     */
    private function seedGiftPurchases(
        Wedding $wedding,
        array $purchasesData,
        array $giftsByTitle,
        GiftWalletService $giftWalletService,
        PlatformSetting $settings,
    ): void {
        foreach ($purchasesData as $purchaseData) {
            if (GiftPurchase::query()->where('gateway_transaction_id', $purchaseData['transaction_id'])->exists()) {
                continue;
            }

            $item = $giftsByTitle[$purchaseData['gift_title']] ?? null;

            if ($item === null || ! $item->is_active || $item->isSoldOut()) {
                continue;
            }

            $installments = max(1, (int) ($purchaseData['installments'] ?? 1));
            $installmentOption = $purchaseData['payment_method'] === GiftPurchase::METHOD_CREDIT_CARD
                ? InstallmentCalculator::forInstallmentCount((float) $item->base_price, $installments, $settings)
                : null;

            $purchase = $giftWalletService->createPendingPurchase($wedding, $item, [
                'guest_name' => $purchaseData['guest_name'],
                'guest_email' => $purchaseData['guest_email'],
                'guest_message' => $purchaseData['guest_message'],
                'payment_method' => $purchaseData['payment_method'],
                'installments' => $installmentOption?->installments ?? $installments,
                'installment_amount' => $installmentOption?->installmentAmount,
                'installment_interest_amount' => $installmentOption?->interestAmount ?? 0.0,
                'buyer_total_amount' => $installmentOption?->totalAmount,
                'card_brand' => $purchaseData['card_brand'] ?? null,
                'card_last_four' => $purchaseData['card_last_four'] ?? null,
                'gateway_provider' => $purchaseData['gateway_provider'] ?? GiftPurchase::PROVIDER_SIMULATED,
                'gateway_transaction_id' => $purchaseData['transaction_id'],
                'gateway_status' => $purchaseData['gateway_status'] ?? 'pending',
                'gateway_status_detail' => $purchaseData['gateway_status_detail'] ?? null,
            ]);

            if ($purchaseData['payment_method'] === GiftPurchase::METHOD_PIX) {
                $purchase->update([
                    'pix_qr_code' => $giftWalletService->generatePixPayload($purchase),
                ]);
            }

            $targetStatus = $purchaseData['target_status'];

            if ($targetStatus === GiftPurchase::STATUS_PAID) {
                $giftWalletService->confirmPurchase($purchase);
            } elseif ($targetStatus === GiftPurchase::STATUS_FAILED) {
                $giftWalletService->markPurchaseFailed(
                    $purchase,
                    $purchaseData['gateway_status'] ?? 'cc_rejected_insufficient_amount',
                    $purchaseData['gateway_status_detail'] ?? 'Saldo insuficiente no cartão simulado.',
                );
            }

            $giftsByTitle[$purchaseData['gift_title']] = $item->fresh();
        }
    }

    /**
     * @param  list<array<string, mixed>>  $withdrawalsData
     */
    private function seedWithdrawals(Wedding $wedding, array $withdrawalsData, GiftWalletService $giftWalletService): void
    {
        if (! $wedding->hasPixKeyConfigured()) {
            return;
        }

        foreach ($withdrawalsData as $withdrawalData) {
            $amount = round((float) $withdrawalData['amount'], 2);

            $alreadySeeded = WalletWithdrawal::query()
                ->where('wedding_id', $wedding->id)
                ->where('amount', $amount)
                ->exists();

            if ($alreadySeeded) {
                continue;
            }

            $withdrawal = $giftWalletService->requestWithdrawal($wedding, $amount);

            if ($withdrawalData['target_status'] === WalletWithdrawal::STATUS_APPROVED_PAID) {
                $giftWalletService->approveWithdrawal($withdrawal);
            }

            $wedding = $wedding->fresh();
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function couplesCatalog(): array
    {
        $baseMonth = now()->startOfMonth();

        return [
            [
                'email' => 'noivos@nossovoto.com.br',
                'user_name' => 'Ana & Lucas',
                'slug' => 'ana-e-lucas',
                'partner_1_name' => 'Ana',
                'partner_2_name' => 'Lucas',
                'wedding_date' => now()->addMonths(6)->toDateString(),
                'city' => 'São Paulo',
                'state' => 'SP',
                'venue_name' => 'Espaço Jardim Paulista',
                'estimated_budget' => 65000.00,
                'gift_fee_acknowledged_at' => now(),
                'pix_key_type' => Wedding::PIX_KEY_CPF,
                'pix_key' => '123.456.789-00',
                'checklist_progress' => ['mode' => 'balanced'],
                'vendors' => [
                    [
                        'profile_slug' => 'atelie-terracota-eventos',
                        'vendor_name' => 'Ateliê Terracota Eventos',
                        'category' => 'decoracao',
                        'contact_name' => 'Beatriz Almeida',
                        'contact_phone' => '(11) 98888-7777',
                        'contact_email' => 'fornecedor@nossovoto.com.br',
                        'estimated_amount' => 10000.00,
                        'contracted_amount' => 11500.00,
                        'paid_amount' => 4000.00,
                        'status' => WeddingVendor::STATUS_CONTRACTED,
                        'notes' => 'Inclui buquê, arco floral e arranjos das mesas em tons terracota.',
                    ],
                    [
                        'profile_slug' => 'olhar-terracota-fotografia',
                        'vendor_name' => 'Olhar Terracota Fotografia',
                        'category' => 'fotografia',
                        'contact_name' => 'Rafael Mendes',
                        'contact_phone' => '(11) 96543-2109',
                        'contact_email' => 'contato@olharterracota.com.br',
                        'estimated_amount' => 7500.00,
                        'contracted_amount' => 7200.00,
                        'paid_amount' => 2500.00,
                        'status' => WeddingVendor::STATUS_CONTRACTED,
                        'notes' => 'Cobertura completa desde o making of até a pista de dança.',
                        'has_paid_pinterest_unlock' => true,
                    ],
                    [
                        'profile_slug' => 'mariana-costa-cerimonial',
                        'vendor_name' => 'Mariana Costa Cerimonial',
                        'category' => 'cerimonialista',
                        'contact_name' => 'Mariana Costa',
                        'contact_phone' => '(11) 97345-6789',
                        'contact_email' => 'mariana@cerimonial.com.br',
                        'estimated_amount' => 5500.00,
                        'contracted_amount' => 0.00,
                        'paid_amount' => 0.00,
                        'status' => WeddingVendor::STATUS_QUOTING,
                        'notes' => 'Reunião de alinhamento marcada para revisão do cronograma.',
                    ],
                    [
                        'profile_slug' => 'espaco-jardim-paulista',
                        'vendor_name' => 'Espaço Jardim Paulista',
                        'category' => 'espaco',
                        'contact_name' => 'Clara Vasconcelos',
                        'contact_phone' => '(11) 99123-4567',
                        'contact_email' => 'contato@espacojardimpaulista.com.br',
                        'estimated_amount' => 18000.00,
                        'contracted_amount' => 18000.00,
                        'paid_amount' => 18000.00,
                        'status' => WeddingVendor::STATUS_PAID,
                        'notes' => 'Reserva do salão e área externa para cerimônia ao pôr do sol quitada.',
                    ],
                    [
                        'profile_slug' => null,
                        'vendor_name' => 'Buffet Sabor & Arte',
                        'category' => 'buffet',
                        'contact_name' => 'Chef Rodrigo Lima',
                        'contact_phone' => '(11) 98444-1122',
                        'contact_email' => 'contato@saborearte.com.br',
                        'estimated_amount' => 14000.00,
                        'contracted_amount' => 13500.00,
                        'paid_amount' => 5000.00,
                        'status' => WeddingVendor::STATUS_CONTRACTED,
                        'notes' => 'Cardápio empratado para 140 convidados com ilha de frios.',
                        'is_pinterest_authorized' => false,
                    ],
                    [
                        'profile_slug' => null,
                        'vendor_name' => 'Quarteto Harmonia',
                        'category' => 'musica',
                        'contact_name' => 'Eduardo Martins',
                        'contact_phone' => '(11) 97555-3344',
                        'contact_email' => 'contato@quartetoharmonia.com.br',
                        'estimated_amount' => 4000.00,
                        'contracted_amount' => 0.00,
                        'paid_amount' => 0.00,
                        'status' => WeddingVendor::STATUS_QUOTING,
                        'notes' => 'Aguardando orçamento para formação completa de cordas na cerimônia.',
                    ],
                ],
                'events' => [
                    [
                        'vendor_name' => 'Espaço Jardim Paulista',
                        'title' => 'Visita técnica inicial e medição do altar',
                        'event_type' => WeddingEvent::TYPE_REUNIAO,
                        'event_date' => $baseMonth->copy()->subDays(10)->toDateString(),
                        'start_time' => '15:00',
                        'end_time' => '16:30',
                        'location' => 'Espaço Jardim Paulista — Jardins, São Paulo',
                        'assigned_to' => WeddingEvent::ASSIGNED_AMBOS,
                        'status' => WeddingEvent::STATUS_CONCLUIDO,
                        'notes' => 'Definido posicionamento do arco floral e cobertura reserva em caso de chuva.',
                    ],
                    [
                        'vendor_name' => 'Ateliê Terracota Eventos',
                        'title' => 'Reunião de paleta floral e mesa posta',
                        'event_type' => WeddingEvent::TYPE_REUNIAO,
                        'event_date' => $baseMonth->copy()->addDays(12)->toDateString(),
                        'start_time' => '10:30',
                        'end_time' => '12:00',
                        'location' => 'Showroom Ateliê Terracota',
                        'assigned_to' => WeddingEvent::ASSIGNED_PARTNER_1,
                        'status' => WeddingEvent::STATUS_AGENDADO,
                        'notes' => 'Levar referências salvas no moodboard do Pinterest.',
                    ],
                    [
                        'vendor_name' => 'Buffet Sabor & Arte',
                        'title' => 'Degustação do menu de jantar e sobremesas',
                        'event_type' => WeddingEvent::TYPE_DEGUSTACAO,
                        'event_date' => $baseMonth->copy()->addDays(19)->toDateString(),
                        'start_time' => '19:30',
                        'end_time' => '21:30',
                        'location' => 'Cozinha Experimental Sabor & Arte',
                        'assigned_to' => WeddingEvent::ASSIGNED_AMBOS,
                        'status' => WeddingEvent::STATUS_AGENDADO,
                        'notes' => 'Confirmar opção vegetariana e restrições sem glúten.',
                    ],
                    [
                        'vendor_name' => null,
                        'title' => 'Primeira prova do vestido de noiva',
                        'event_type' => WeddingEvent::TYPE_PROVA,
                        'event_date' => $baseMonth->copy()->addMonths(1)->day(14)->toDateString(),
                        'start_time' => '14:00',
                        'end_time' => '15:30',
                        'location' => 'Atelier Vila Nova Conceição',
                        'assigned_to' => WeddingEvent::ASSIGNED_PARTNER_1,
                        'status' => WeddingEvent::STATUS_AGENDADO,
                        'notes' => 'Levar o sapato escolhido para ajuste exato da barra.',
                    ],
                    [
                        'vendor_name' => 'Olhar Terracota Fotografia',
                        'title' => 'Pagamento da segunda parcela de fotografia',
                        'event_type' => WeddingEvent::TYPE_PAGAMENTO,
                        'event_date' => $baseMonth->copy()->addMonths(1)->day(25)->toDateString(),
                        'start_time' => '09:00',
                        'end_time' => null,
                        'location' => 'Transferência Pix',
                        'assigned_to' => WeddingEvent::ASSIGNED_PARTNER_2,
                        'status' => WeddingEvent::STATUS_AGENDADO,
                        'notes' => 'Enviar comprovante pelo portal de acompanhamento.',
                    ],
                    [
                        'vendor_name' => 'Mariana Costa Cerimonial',
                        'title' => 'Habilitação de casamento civil no cartório',
                        'event_type' => WeddingEvent::TYPE_DOCUMENTO,
                        'event_date' => $baseMonth->copy()->addMonths(2)->day(9)->toDateString(),
                        'start_time' => '11:00',
                        'end_time' => '12:00',
                        'location' => 'Cartório de Registro Civil — Subdistrito Cerqueira César',
                        'assigned_to' => WeddingEvent::ASSIGNED_CERIMONIALISTA,
                        'status' => WeddingEvent::STATUS_CANCELADO,
                        'created_by_side' => WeddingEvent::SIDE_CERIMONIALISTA,
                        'notes' => 'Remarcado para o mês seguinte aguardando certidões atualizadas.',
                    ],
                ],
                'inspirations' => [
                    [
                        'category' => PinterestInspiration::CATEGORY_DECORACAO,
                        'categories' => [
                            PinterestInspiration::CATEGORY_DECORACAO,
                            PinterestInspiration::CATEGORY_BUQUE_FLORES,
                            PinterestInspiration::CATEGORY_CERIMONIA_ESPACO,
                        ],
                        'type' => PinterestInspiration::TYPE_BOARD,
                        'title' => 'Cerimônia Terracota & Flores Secas',
                        'pinterest_url' => 'https://br.pinterest.com/anaelucas/cerimonia-terracota-flores-secas/',
                        'image_url' => null,
                        'bride_notes' => 'Paleta quente para o altar ao pôr do sol com folhagens secas e velas.',
                        'source' => PinterestInspiration::SOURCE_WEB,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_MAQUIAGEM,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Make Glow Natural com Delineado Suave',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654321001/',
                        'image_url' => null,
                        'bride_notes' => 'Pele iluminada e batom nude rosado para durar até o fim da festa.',
                        'source' => PinterestInspiration::SOURCE_CHROME_EXTENSION,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_PENTEADO,
                        'categories' => [
                            PinterestInspiration::CATEGORY_PENTEADO,
                            PinterestInspiration::CATEGORY_ALIANCAS_ACESSORIOS,
                        ],
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Coque Baixo Desconstruído com Grinalda',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654321002/',
                        'image_url' => null,
                        'bride_notes' => 'Mechas soltas na frente para emoldurar o rosto e combinar com o véu.',
                        'source' => PinterestInspiration::SOURCE_PWA_SHARE,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_FOTOGRAFIA,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Retrato Golden Hour com Véu ao Vento',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654321003/',
                        'image_url' => null,
                        'bride_notes' => 'Enquadramento aberto na luz dourada logo após a saída da cerimônia.',
                        'source' => PinterestInspiration::SOURCE_WEB,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_VESTIDO_TRAJES,
                        'categories' => [
                            PinterestInspiration::CATEGORY_VESTIDO_TRAJES,
                            PinterestInspiration::CATEGORY_BUQUE_FLORES,
                        ],
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Vestido Fluido com Mangas Bufantes e Terno Linho Areia',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654321004/',
                        'image_url' => null,
                        'bride_notes' => 'Paleta terracota para as madrinhas e linho claro para o noivo.',
                        'source' => PinterestInspiration::SOURCE_WEB,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_CONVITES_PAPELARIA,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Convite Papel Algodão com Lacre de Cera Terracota',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654321005/',
                        'image_url' => null,
                        'bride_notes' => 'Tipografia serifada clássica e menu individual com o mesmo monograma.',
                        'source' => PinterestInspiration::SOURCE_CHROME_EXTENSION,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_BUQUE_FLORES,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Buquê Assimétrico com Rosas Jardim e Capim-dos-Pampas',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654321006/',
                        'image_url' => null,
                        'bride_notes' => 'Fitas de seda crua caindo do caule e lapela combinando para o noivo.',
                        'source' => PinterestInspiration::SOURCE_WEB,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_LEMBRANCINHAS_MIMOS,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Caixa de Padrinhos com Vela Aromática e Gravata Terracota',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654321007/',
                        'image_url' => null,
                        'bride_notes' => 'Incluir manual dos padrinhos impresso em papel texturizado.',
                        'source' => PinterestInspiration::SOURCE_PWA_SHARE,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_CERIMONIA_ESPACO,
                        'type' => PinterestInspiration::TYPE_BOARD,
                        'title' => 'Layout Cerimônia ao Ar Livre & Iluminação Varal de Luzes',
                        'pinterest_url' => 'https://br.pinterest.com/anaelucas/layout-cerimonia-espaco/',
                        'image_url' => null,
                        'bride_notes' => 'Altar voltado para o jardim com corredores de cadeiras em madeira.',
                        'source' => PinterestInspiration::SOURCE_WEB,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_ALIANCAS_ACESSORIOS,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Alianças Ouro Rosé Chanfradas e Grinalda Folhas Douradas',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654321008/',
                        'image_url' => null,
                        'bride_notes' => 'Brincos pequenos de pérola para equilibrar com a grinalda.',
                        'source' => PinterestInspiration::SOURCE_CHROME_EXTENSION,
                    ],
                ],
                'gifts' => [
                    [
                        'title' => 'Jantar Romântico à Luz de Velas',
                        'description' => 'Um jantar especial para celebrarmos os primeiros dias da nossa lua de mel.',
                        'category' => GiftItem::CATEGORY_LUA_DE_MEL,
                        'base_price' => 250.00,
                        'quota_total' => 4,
                        'is_active' => true,
                    ],
                    [
                        'title' => 'Cafeteira Expresso para a Casa Nova',
                        'description' => 'Para começarmos todas as manhãs com café fresquinho juntos.',
                        'category' => GiftItem::CATEGORY_CASA_NOVA,
                        'base_price' => 320.00,
                        'quota_total' => 1,
                        'is_active' => true,
                    ],
                    [
                        'title' => 'Passeio de Barco ao Pôr do Sol',
                        'description' => 'Uma experiência inesquecível durante a viagem de casamento.',
                        'category' => GiftItem::CATEGORY_EXPERIENCIAS,
                        'base_price' => 180.00,
                        'quota_total' => 6,
                        'is_active' => true,
                    ],
                    [
                        'title' => 'Brinde dos Noivos com Espumante',
                        'description' => 'Garrafa especial para celebrarmos cada aniversário de casamento.',
                        'category' => GiftItem::CATEGORY_JANTAR,
                        'base_price' => 150.00,
                        'quota_total' => 5,
                        'is_active' => true,
                    ],
                    [
                        'title' => 'Jogo de Taças de Cristal',
                        'description' => 'Conjunto pausado temporariamente após ajuste da lista.',
                        'category' => GiftItem::CATEGORY_OUTROS,
                        'base_price' => 280.00,
                        'quota_total' => 2,
                        'is_active' => false,
                    ],
                ],
                'purchases' => [
                    [
                        'transaction_id' => 'seed_ana_lucas_pix_01',
                        'gift_title' => 'Jantar Romântico à Luz de Velas',
                        'guest_name' => 'Tia Márcia & Tio Paulo',
                        'guest_email' => 'marcia.paulo@exemplo.com.br',
                        'guest_message' => 'Que esse jantar seja o primeiro de muitos momentos inesquecíveis!',
                        'payment_method' => GiftPurchase::METHOD_PIX,
                        'gateway_status' => 'approved',
                        'target_status' => GiftPurchase::STATUS_PAID,
                    ],
                    [
                        'transaction_id' => 'seed_ana_lucas_card_02',
                        'gift_title' => 'Cafeteira Expresso para a Casa Nova',
                        'guest_name' => 'Gabriel Nogueira (Padrinho)',
                        'guest_email' => 'gabriel.nogueira@exemplo.com.br',
                        'guest_message' => 'Todo casamento feliz começa com um ótimo café da manhã!',
                        'payment_method' => GiftPurchase::METHOD_CREDIT_CARD,
                        'installments' => 3,
                        'card_brand' => 'visa',
                        'card_last_four' => '4242',
                        'gateway_status' => 'approved',
                        'target_status' => GiftPurchase::STATUS_PAID,
                    ],
                    [
                        'transaction_id' => 'seed_ana_lucas_pix_pending_03',
                        'gift_title' => 'Jantar Romântico à Luz de Velas',
                        'guest_name' => 'Juliana Ferraz',
                        'guest_email' => 'juliana.ferraz@exemplo.com.br',
                        'guest_message' => 'Mal posso esperar para celebrar com vocês!',
                        'payment_method' => GiftPurchase::METHOD_PIX,
                        'gateway_status' => 'pending',
                        'target_status' => GiftPurchase::STATUS_PENDING,
                    ],
                    [
                        'transaction_id' => 'seed_ana_lucas_card_failed_04',
                        'gift_title' => 'Passeio de Barco ao Pôr do Sol',
                        'guest_name' => 'Henrique Prado',
                        'guest_email' => 'henrique.prado@exemplo.com.br',
                        'guest_message' => null,
                        'payment_method' => GiftPurchase::METHOD_CREDIT_CARD,
                        'installments' => 2,
                        'card_brand' => 'mastercard',
                        'card_last_four' => '5100',
                        'gateway_status' => 'cc_rejected_insufficient_amount',
                        'gateway_status_detail' => 'Limite insuficiente no cartão.',
                        'target_status' => GiftPurchase::STATUS_FAILED,
                    ],
                ],
                'withdrawals' => [
                    [
                        'amount' => 150.00,
                        'target_status' => WalletWithdrawal::STATUS_APPROVED_PAID,
                    ],
                    [
                        'amount' => 100.00,
                        'target_status' => WalletWithdrawal::STATUS_REQUESTED,
                    ],
                ],
            ],
            [
                'email' => 'carla.rafael@nossovoto.com.br',
                'user_name' => 'Carla & Rafael',
                'slug' => 'carla-e-rafael',
                'partner_1_name' => 'Carla',
                'partner_2_name' => 'Rafael',
                'wedding_date' => now()->addDays(45)->toDateString(),
                'city' => 'Campinas',
                'state' => 'SP',
                'venue_name' => 'Villa do Sol Eventos',
                'estimated_budget' => 85000.00,
                'gift_fee_acknowledged_at' => now(),
                'pix_key_type' => Wedding::PIX_KEY_EMAIL,
                'pix_key' => 'carla.rafael@nossovoto.com.br',
                'checklist_progress' => ['mode' => 'advanced'],
                'vendors' => [
                    [
                        'profile_slug' => 'villa-do-sol-eventos',
                        'vendor_name' => 'Villa do Sol Eventos',
                        'category' => 'espaco',
                        'contact_name' => 'Renata Campos',
                        'contact_phone' => '(19) 99201-5566',
                        'contact_email' => 'fazenda@villasolcampinas.com.br',
                        'estimated_amount' => 38000.00,
                        'contracted_amount' => 42000.00,
                        'paid_amount' => 35000.00,
                        'status' => WeddingVendor::STATUS_CONTRACTED,
                        'notes' => 'Locação completa da fazenda + decoração floral da cerimônia e salão.',
                    ],
                    [
                        'profile_slug' => 'hora-dourada-filmes-e-fotos',
                        'vendor_name' => 'Hora Dourada Filmes & Fotos',
                        'category' => 'fotografia',
                        'contact_name' => 'Thiago Peixoto',
                        'contact_phone' => '(19) 99302-6677',
                        'contact_email' => 'lentes@horadourada.com.br',
                        'estimated_amount' => 11000.00,
                        'contracted_amount' => 11500.00,
                        'paid_amount' => 11500.00,
                        'status' => WeddingVendor::STATUS_PAID,
                        'notes' => 'Cobertura foto + filme drone + same day edit.',
                    ],
                    [
                        'profile_slug' => 'mesa-afetiva-gastronomia',
                        'vendor_name' => 'Mesa Afetiva Gastronomia',
                        'category' => 'buffet',
                        'contact_name' => 'Chef Patrícia Moura',
                        'contact_phone' => '(19) 99403-7788',
                        'contact_email' => 'gastronomia@mesaafetiva.com.br',
                        'estimated_amount' => 28000.00,
                        'contracted_amount' => 31000.00,
                        'paid_amount' => 22000.00,
                        'status' => WeddingVendor::STATUS_CONTRACTED,
                        'notes' => 'Adicional de mesa de antepastos e lanchinho da madrugada.',
                    ],
                    [
                        'profile_slug' => null,
                        'vendor_name' => 'Aline Freitas Assessoria',
                        'category' => 'cerimonialista',
                        'contact_name' => 'Aline Freitas',
                        'contact_phone' => '(19) 99811-2244',
                        'contact_email' => 'aline@freitasassessoria.com.br',
                        'estimated_amount' => 7000.00,
                        'contracted_amount' => 7000.00,
                        'paid_amount' => 5000.00,
                        'status' => WeddingVendor::STATUS_CONTRACTED,
                        'notes' => 'Cerimonial completo com 4 assistentes no dia do evento.',
                    ],
                ],
                'events' => [
                    [
                        'vendor_name' => 'Aline Freitas Assessoria',
                        'title' => 'Reunião final de roteiro e cortejo',
                        'event_type' => WeddingEvent::TYPE_REUNIAO,
                        'event_date' => $baseMonth->copy()->addDays(10)->toDateString(),
                        'start_time' => '18:00',
                        'end_time' => '19:30',
                        'location' => 'Videochamada Google Meet',
                        'assigned_to' => WeddingEvent::ASSIGNED_AMBOS,
                        'status' => WeddingEvent::STATUS_AGENDADO,
                        'created_by_side' => WeddingEvent::SIDE_CERIMONIALISTA,
                        'notes' => 'Validar ordem de entrada dos padrinhos e horários dos fornecedores.',
                    ],
                    [
                        'vendor_name' => 'Mesa Afetiva Gastronomia',
                        'title' => 'Quitação da parcela final do buffet',
                        'event_type' => WeddingEvent::TYPE_PAGAMENTO,
                        'event_date' => $baseMonth->copy()->addDays(20)->toDateString(),
                        'start_time' => '10:00',
                        'end_time' => null,
                        'location' => 'Transferência Pix',
                        'assigned_to' => WeddingEvent::ASSIGNED_PARTNER_2,
                        'status' => WeddingEvent::STATUS_AGENDADO,
                        'notes' => 'Saldo de R$ 9.000,00 referente à lista final de convidados.',
                    ],
                    [
                        'vendor_name' => null,
                        'title' => 'Prova final do vestido e traje',
                        'event_type' => WeddingEvent::TYPE_PROVA,
                        'event_date' => $baseMonth->copy()->addDays(24)->toDateString(),
                        'start_time' => '16:00',
                        'end_time' => '17:30',
                        'location' => 'Cambuí, Campinas',
                        'assigned_to' => WeddingEvent::ASSIGNED_AMBOS,
                        'status' => WeddingEvent::STATUS_AGENDADO,
                        'notes' => 'Retirada prevista para a semana do casamento.',
                    ],
                    [
                        'vendor_name' => 'Hora Dourada Filmes & Fotos',
                        'title' => 'Ensaio pré-wedding no bosque',
                        'event_type' => WeddingEvent::TYPE_OUTRO,
                        'event_date' => $baseMonth->copy()->subDays(12)->toDateString(),
                        'start_time' => '16:30',
                        'end_time' => '18:30',
                        'location' => 'Fazenda Villa do Sol — Campinas',
                        'assigned_to' => WeddingEvent::ASSIGNED_AMBOS,
                        'status' => WeddingEvent::STATUS_CONCLUIDO,
                        'notes' => 'Fotos entregues e selecionadas para o porta-retratos da recepção.',
                    ],
                ],
                'inspirations' => [
                    [
                        'category' => PinterestInspiration::CATEGORY_CERIMONIA_ESPACO,
                        'categories' => [
                            PinterestInspiration::CATEGORY_CERIMONIA_ESPACO,
                            PinterestInspiration::CATEGORY_DECORACAO,
                        ],
                        'type' => PinterestInspiration::TYPE_BOARD,
                        'title' => 'Casamento no Campo ao Pôr do Sol em Campinas',
                        'pinterest_url' => 'https://br.pinterest.com/carlaerafael/casamento-no-campo/',
                        'image_url' => null,
                        'bride_notes' => 'Cadeiras de madeira e corredor com pétalas brancas.',
                        'source' => PinterestInspiration::SOURCE_WEB,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_DECORACAO,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Mesa Comunitária com Velas e Folhagens Verdes',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654322001/',
                        'image_url' => null,
                        'bride_notes' => 'Guardanapos em linho cru com ramo de alecrim.',
                        'source' => PinterestInspiration::SOURCE_CHROME_EXTENSION,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_FOTOGRAFIA,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Fotos Noturnas com Sparklers na Pista',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654322002/',
                        'image_url' => null,
                        'bride_notes' => 'Organizar sparklers com a cerimonialista logo após a abertura da pista.',
                        'source' => PinterestInspiration::SOURCE_WEB,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_LEMBRANCINHAS_MIMOS,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Pote de Mel Artesanal como Lembrancinha',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654322003/',
                        'image_url' => null,
                        'bride_notes' => 'Etiqueta kraft personalizada com monograma do casal.',
                        'source' => PinterestInspiration::SOURCE_PWA_SHARE,
                    ],
                ],
                'gifts' => [
                    [
                        'title' => 'Diária em Hotel Boutique na Serra',
                        'description' => 'Ajude a tornar nossa primeira parada da lua de mel ainda mais especial.',
                        'category' => GiftItem::CATEGORY_LUA_DE_MEL,
                        'base_price' => 400.00,
                        'quota_total' => 5,
                        'is_active' => true,
                    ],
                    [
                        'title' => 'Passagens Aéreas da Lua de Mel',
                        'description' => 'Cota para nossa viagem dos sonhos logo após o grande dia.',
                        'category' => GiftItem::CATEGORY_LUA_DE_MEL,
                        'base_price' => 600.00,
                        'quota_total' => 4,
                        'is_active' => true,
                    ],
                    [
                        'title' => 'Adega Climatizada para a Sala',
                        'description' => 'Para guardarmos os vinhos celebrando nossas bodas.',
                        'category' => GiftItem::CATEGORY_CASA_NOVA,
                        'base_price' => 220.00,
                        'quota_total' => 3,
                        'is_active' => true,
                    ],
                ],
                'purchases' => [
                    [
                        'transaction_id' => 'seed_carla_rafael_pix_01',
                        'gift_title' => 'Diária em Hotel Boutique na Serra',
                        'guest_name' => 'Fernanda & Marcelo Souza',
                        'guest_email' => 'fernanda.marcelo@exemplo.com.br',
                        'guest_message' => 'Aproveitem cada minuto desse descanso merecido!',
                        'payment_method' => GiftPurchase::METHOD_PIX,
                        'gateway_status' => 'approved',
                        'target_status' => GiftPurchase::STATUS_PAID,
                    ],
                    [
                        'transaction_id' => 'seed_carla_rafael_card_02',
                        'gift_title' => 'Passagens Aéreas da Lua de Mel',
                        'guest_name' => 'Roberto Almeida',
                        'guest_email' => 'roberto.almeida@exemplo.com.br',
                        'guest_message' => 'Boa viagem ao casal! Felicidades infinitas.',
                        'payment_method' => GiftPurchase::METHOD_CREDIT_CARD,
                        'installments' => 6,
                        'card_brand' => 'mastercard',
                        'card_last_four' => '8811',
                        'gateway_status' => 'approved',
                        'target_status' => GiftPurchase::STATUS_PAID,
                    ],
                ],
                'withdrawals' => [
                    [
                        'amount' => 500.00,
                        'target_status' => WalletWithdrawal::STATUS_APPROVED_PAID,
                    ],
                ],
            ],
            [
                'email' => 'juliana.pedro@nossovoto.com.br',
                'user_name' => 'Juliana & Pedro',
                'slug' => 'juliana-e-pedro',
                'partner_1_name' => 'Juliana',
                'partner_2_name' => 'Pedro',
                'wedding_date' => now()->addMonths(11)->toDateString(),
                'city' => 'Rio de Janeiro',
                'state' => 'RJ',
                'venue_name' => 'Casa Santa Teresa',
                'estimated_budget' => 110000.00,
                'gift_fee_acknowledged_at' => now(),
                'pix_key_type' => Wedding::PIX_KEY_CPF,
                'pix_key' => null,
                'checklist_progress' => ['mode' => 'early'],
                'vendors' => [
                    [
                        'profile_slug' => 'carioca-votos-assessoria',
                        'vendor_name' => 'Carioca Votos Assessoria',
                        'category' => 'cerimonialista',
                        'contact_name' => 'Luísa Ribeiro',
                        'contact_phone' => '(21) 99504-8899',
                        'contact_email' => 'cerimonial@cariocavotos.com.br',
                        'estimated_amount' => 8000.00,
                        'contracted_amount' => 7800.00,
                        'paid_amount' => 2600.00,
                        'status' => WeddingVendor::STATUS_CONTRACTED,
                        'notes' => 'Assessoria completa para curadoria dos fornecedores no Rio.',
                    ],
                    [
                        'profile_slug' => 'tracos-de-algodao-papelaria',
                        'vendor_name' => 'Traços de Algodão Papelaria',
                        'category' => 'outros',
                        'contact_name' => 'Sofia Werneck',
                        'contact_phone' => '(21) 99605-9900',
                        'contact_email' => 'papelaria@tracosdealgodao.com.br',
                        'estimated_amount' => 3500.00,
                        'contracted_amount' => 0.00,
                        'paid_amount' => 0.00,
                        'status' => WeddingVendor::STATUS_QUOTING,
                        'notes' => 'Orçamento de convites em papel algodão e Save the Date.',
                    ],
                    [
                        'profile_slug' => null,
                        'vendor_name' => 'Casa Santa Teresa Eventos',
                        'category' => 'espaco',
                        'contact_name' => 'André Vasques',
                        'contact_phone' => '(21) 99222-4455',
                        'contact_email' => 'eventos@casasantateresa.com.br',
                        'estimated_amount' => 28000.00,
                        'contracted_amount' => 0.00,
                        'paid_amount' => 0.00,
                        'status' => WeddingVendor::STATUS_QUOTING,
                        'notes' => 'Pré-reserva solicitada para sábado de primavera.',
                    ],
                ],
                'events' => [
                    [
                        'vendor_name' => 'Carioca Votos Assessoria',
                        'title' => 'Reunião de definição de orçamento e estilo',
                        'event_type' => WeddingEvent::TYPE_REUNIAO,
                        'event_date' => $baseMonth->copy()->addDays(8)->toDateString(),
                        'start_time' => '19:00',
                        'end_time' => '20:30',
                        'location' => 'Ipanema, Rio de Janeiro',
                        'assigned_to' => WeddingEvent::ASSIGNED_AMBOS,
                        'status' => WeddingEvent::STATUS_AGENDADO,
                        'notes' => 'Definir lista preliminar de convidados e prioridades.',
                    ],
                    [
                        'vendor_name' => 'Casa Santa Teresa Eventos',
                        'title' => 'Visita guiada ao casarão em Santa Teresa',
                        'event_type' => WeddingEvent::TYPE_REUNIAO,
                        'event_date' => $baseMonth->copy()->addMonths(1)->day(16)->toDateString(),
                        'start_time' => '16:00',
                        'end_time' => '17:30',
                        'location' => 'Santa Teresa, Rio de Janeiro',
                        'assigned_to' => WeddingEvent::ASSIGNED_AMBOS,
                        'status' => WeddingEvent::STATUS_AGENDADO,
                        'notes' => 'Avaliar vista do pôr do sol e logística de vans para convidados.',
                    ],
                ],
                'inspirations' => [
                    [
                        'category' => PinterestInspiration::CATEGORY_CERIMONIA_ESPACO,
                        'type' => PinterestInspiration::TYPE_BOARD,
                        'title' => 'Casarão Histórico & Vista Tropical no Rio',
                        'pinterest_url' => 'https://br.pinterest.com/julianaepedro/casarao-rio/',
                        'image_url' => null,
                        'bride_notes' => 'Cerimônia no terraço com música instrumental.',
                        'source' => PinterestInspiration::SOURCE_WEB,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_VESTIDO_TRAJES,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Vestido Minimalista em Crepe Seda',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654323001/',
                        'image_url' => null,
                        'bride_notes' => 'Decote quadrado leve e fenda sutil.',
                        'source' => PinterestInspiration::SOURCE_CHROME_EXTENSION,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_CONVITES_PAPELARIA,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Convite com Ilustração Botânica Carioca',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654323002/',
                        'image_url' => null,
                        'bride_notes' => 'Aquarela discreta em tons areia e verde oliva.',
                        'source' => PinterestInspiration::SOURCE_WEB,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_BUQUE_FLORES,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Buquê Orgânico com Orquídeas Brancas',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654323003/',
                        'image_url' => null,
                        'bride_notes' => 'Leveza e caimento natural.',
                        'source' => PinterestInspiration::SOURCE_PWA_SHARE,
                    ],
                ],
                'gifts' => [
                    [
                        'title' => 'Passeio de Veleiro na Baía de Guanabara',
                        'description' => 'Um brinde especial para comemorar o início da vida a dois.',
                        'category' => GiftItem::CATEGORY_EXPERIENCIAS,
                        'base_price' => 350.00,
                        'quota_total' => 4,
                        'is_active' => true,
                    ],
                    [
                        'title' => 'Cota para Mobiliário da Varanda',
                        'description' => 'Para recebermos amigos e família em nossa casa nova.',
                        'category' => GiftItem::CATEGORY_CASA_NOVA,
                        'base_price' => 500.00,
                        'quota_total' => 3,
                        'is_active' => true,
                    ],
                ],
                'purchases' => [],
                'withdrawals' => [],
            ],
            [
                'email' => 'fernanda.thiago@nossovoto.com.br',
                'user_name' => 'Fernanda & Thiago',
                'slug' => 'fernanda-e-thiago',
                'partner_1_name' => 'Fernanda',
                'partner_2_name' => 'Thiago',
                'wedding_date' => now()->addMonths(3)->toDateString(),
                'city' => 'São Paulo',
                'state' => 'SP',
                'venue_name' => 'Ateliê Terracota Eventos',
                'estimated_budget' => 48000.00,
                'gift_fee_acknowledged_at' => now(),
                'pix_key_type' => Wedding::PIX_KEY_PHONE,
                'pix_key' => '(11) 99444-3322',
                'checklist_progress' => ['mode' => 'moderate'],
                'vendors' => [
                    [
                        'profile_slug' => 'atelie-terracota-eventos',
                        'vendor_name' => 'Ateliê Terracota Eventos',
                        'category' => 'decoracao',
                        'contact_name' => 'Beatriz Almeida',
                        'contact_phone' => '(11) 98888-7777',
                        'contact_email' => 'fornecedor@nossovoto.com.br',
                        'estimated_amount' => 11000.00,
                        'contracted_amount' => 11000.00,
                        'paid_amount' => 5500.00,
                        'status' => WeddingVendor::STATUS_CONTRACTED,
                        'notes' => 'Decoração intimista para mini wedding de 70 convidados.',
                    ],
                    [
                        'profile_slug' => 'sabores-da-estacao-buffet',
                        'vendor_name' => 'Sabores da Estação Buffet',
                        'category' => 'buffet',
                        'contact_name' => 'Chef Renato Dias',
                        'contact_phone' => '(11) 98111-2233',
                        'contact_email' => 'atelier@saboresdaestacao.com.br',
                        'estimated_amount' => 12500.00,
                        'contracted_amount' => 12500.00,
                        'paid_amount' => 6000.00,
                        'status' => WeddingVendor::STATUS_CONTRACTED,
                        'notes' => 'Almoço brunch com estação de pães artesanais e risotos.',
                    ],
                    [
                        'profile_slug' => null,
                        'vendor_name' => 'Estúdio Luz Natural',
                        'category' => 'fotografia',
                        'contact_name' => 'Caio Borges',
                        'contact_phone' => '(11) 96123-9876',
                        'contact_email' => 'contato@estudioluznatural.com.br',
                        'estimated_amount' => 5200.00,
                        'contracted_amount' => 0.00,
                        'paid_amount' => 0.00,
                        'status' => WeddingVendor::STATUS_QUOTING,
                        'notes' => 'Aguardando proposta para cobertura de 6 horas.',
                    ],
                ],
                'events' => [
                    [
                        'vendor_name' => 'Ateliê Terracota Eventos',
                        'title' => 'Aprovação do layout das mesas e louças',
                        'event_type' => WeddingEvent::TYPE_REUNIAO,
                        'event_date' => $baseMonth->copy()->addDays(15)->toDateString(),
                        'start_time' => '11:00',
                        'end_time' => '12:30',
                        'location' => 'Ateliê Terracota — São Paulo',
                        'assigned_to' => WeddingEvent::ASSIGNED_AMBOS,
                        'status' => WeddingEvent::STATUS_AGENDADO,
                        'notes' => 'Escolher sousplats e velas para o almoço.',
                    ],
                    [
                        'vendor_name' => 'Sabores da Estação Buffet',
                        'title' => 'Degustação do brunch e sobremesas',
                        'event_type' => WeddingEvent::TYPE_DEGUSTACAO,
                        'event_date' => $baseMonth->copy()->addMonths(1)->day(10)->toDateString(),
                        'start_time' => '12:30',
                        'end_time' => '14:00',
                        'location' => 'Vila Mariana, São Paulo',
                        'assigned_to' => WeddingEvent::ASSIGNED_AMBOS,
                        'status' => WeddingEvent::STATUS_AGENDADO,
                        'notes' => 'Levar pais dos noivos para degustação.',
                    ],
                    [
                        'vendor_name' => null,
                        'title' => 'Entrada na habilitação do cartório',
                        'event_type' => WeddingEvent::TYPE_DOCUMENTO,
                        'event_date' => $baseMonth->copy()->subDays(5)->toDateString(),
                        'start_time' => '09:30',
                        'end_time' => '10:30',
                        'location' => 'Cartório de Pinheiros',
                        'assigned_to' => WeddingEvent::ASSIGNED_AMBOS,
                        'status' => WeddingEvent::STATUS_CONCLUIDO,
                        'notes' => 'Documentação protocolada sem pendências.',
                    ],
                ],
                'inspirations' => [
                    [
                        'category' => PinterestInspiration::CATEGORY_DECORACAO,
                        'type' => PinterestInspiration::TYPE_BOARD,
                        'title' => 'Mini Wedding Brunch Terracota',
                        'pinterest_url' => 'https://br.pinterest.com/fernandaethiago/mini-wedding-brunch/',
                        'image_url' => null,
                        'bride_notes' => 'Arranjos baixos para facilitar a conversa entre os convidados.',
                        'source' => PinterestInspiration::SOURCE_WEB,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_MAQUIAGEM,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Maquiagem Diurna Fresca com Blush Pêssego',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654324001/',
                        'image_url' => null,
                        'bride_notes' => 'Visual leve para cerimônia de manhã.',
                        'source' => PinterestInspiration::SOURCE_CHROME_EXTENSION,
                    ],
                    [
                        'category' => PinterestInspiration::CATEGORY_ALIANCAS_ACESSORIOS,
                        'type' => PinterestInspiration::TYPE_PIN,
                        'title' => 'Alianças Clássicas Ouro Amarelo Fosco',
                        'pinterest_url' => 'https://br.pinterest.com/pin/987654324002/',
                        'image_url' => null,
                        'bride_notes' => 'Acabamento escovado 4mm.',
                        'source' => PinterestInspiration::SOURCE_WEB,
                    ],
                ],
                'gifts' => [
                    [
                        'title' => 'Degustação de Vinhos na Serra Gaúcha',
                        'description' => 'Para celebrarmos a lua de mel brindando bons momentos.',
                        'category' => GiftItem::CATEGORY_EXPERIENCIAS,
                        'base_price' => 300.00,
                        'quota_total' => 4,
                        'is_active' => true,
                    ],
                    [
                        'title' => 'Jogo de Cama Linho Puro',
                        'description' => 'Conforto para o nosso novo lar.',
                        'category' => GiftItem::CATEGORY_CASA_NOVA,
                        'base_price' => 200.00,
                        'quota_total' => 3,
                        'is_active' => true,
                    ],
                ],
                'purchases' => [
                    [
                        'transaction_id' => 'seed_fernanda_thiago_pix_01',
                        'gift_title' => 'Degustação de Vinhos na Serra Gaúcha',
                        'guest_name' => 'Lucas & Marina Prado',
                        'guest_email' => 'lucas.marina@exemplo.com.br',
                        'guest_message' => 'Um brinde à felicidade de vocês!',
                        'payment_method' => GiftPurchase::METHOD_PIX,
                        'gateway_status' => 'approved',
                        'target_status' => GiftPurchase::STATUS_PAID,
                    ],
                ],
                'withdrawals' => [
                    [
                        'amount' => 120.00,
                        'target_status' => WalletWithdrawal::STATUS_REQUESTED,
                    ],
                ],
            ],
        ];
    }
}
