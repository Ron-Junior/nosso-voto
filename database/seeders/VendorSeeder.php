<?php

namespace Database\Seeders;

use App\Models\BannerCycle;
use App\Models\BannerSubmission;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\VendorBlockedDate;
use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use App\Models\WeddingVendor;
use App\Support\BrazilRegions;
use Illuminate\Database\Seeder;

class VendorSeeder extends Seeder
{
    /**
     * Seed curated vendors, portfolios, blocked dates, manual schedule entries, and banner cycles.
     */
    public function run(): void
    {
        $settings = PlatformSetting::current();

        $profilesBySlug = [];

        foreach ($this->vendorsCatalog() as $vendorData) {
            $user = User::query()->firstOrCreate(
                ['email' => $vendorData['email']],
                [
                    'name' => $vendorData['business_name'],
                    'password' => 'password',
                    'role' => User::ROLE_VENDOR,
                    'city' => $vendorData['city'],
                    'state' => $vendorData['state'],
                    'email_verified_at' => now(),
                ],
            );

            $profile = VendorProfile::query()->firstOrCreate(
                ['slug' => $vendorData['slug']],
                [
                    'user_id' => $user->id,
                    'business_name' => $vendorData['business_name'],
                    'category' => $vendorData['categories'][0],
                    'categories' => $vendorData['categories'],
                    'city' => $vendorData['city'],
                    'state' => $vendorData['state'],
                    'whatsapp' => $vendorData['whatsapp'],
                    'instagram' => $vendorData['instagram'],
                    'preferred_contact_channel' => $vendorData['preferred_contact_channel'] ?? 'whatsapp',
                    'description' => $vendorData['description'],
                    'cover_image_url' => $vendorData['cover_image_url'],
                    'serves_nationwide' => $vendorData['serves_nationwide'] ?? false,
                    'is_regional_highlight' => $vendorData['is_regional_highlight'],
                    'highlight_expires_at' => $vendorData['highlight_expires_at'],
                    'has_paid_portfolio' => $vendorData['has_paid_portfolio'],
                    'portfolio_expires_at' => $vendorData['portfolio_expires_at'],
                    'instagram_user_id' => $vendorData['has_paid_portfolio'] ? 'seed_ig_user_'.$vendorData['slug'] : null,
                    'instagram_access_token' => $vendorData['has_paid_portfolio'] ? 'seed_ig_token_'.$vendorData['slug'] : null,
                    'instagram_token_expires_at' => $vendorData['has_paid_portfolio'] ? now()->addDays(45) : null,
                    'instagram_last_synced_at' => $vendorData['instagram_last_synced_at'] ?? null,
                    'instagram_verified_at' => $vendorData['has_paid_portfolio'] ? now()->subDays(5) : null,
                    'instagram_verified_username' => $vendorData['has_paid_portfolio'] && filled($vendorData['instagram'] ?? null)
                        ? '@'.ltrim(trim((string) $vendorData['instagram']), '@')
                        : null,
                ],
            );

            $baseRegion = BrazilRegions::resolveRegion($vendorData['city'], $vendorData['state']);
            $targetRegions = $vendorData['service_regions'] ?? ($baseRegion !== null ? [$baseRegion] : []);
            if ($targetRegions !== []) {
                $profile->syncServiceRegions($targetRegions);
            }

            if ($vendorData['is_regional_highlight'] && $baseRegion !== null) {
                $profile->regionalHighlights()->firstOrCreate(
                    ['region_slug' => $baseRegion],
                    [
                        'starts_at' => now(),
                        'expires_at' => $vendorData['highlight_expires_at'] ?? now()->addMonth(),
                        'price_paid' => (float) $settings->regional_highlight_monthly_price,
                    ],
                );
            }

            $profilesBySlug[$vendorData['slug']] = $profile;
        }

        $this->seedPortfolioItems($profilesBySlug);
        $this->seedBlockedDates($profilesBySlug);
        $this->seedManualScheduleEntries($profilesBySlug);
        $this->seedBannerCycles($profilesBySlug, $settings);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function vendorsCatalog(): array
    {
        return [
            [
                'email' => 'fornecedor@nossovoto.com.br',
                'slug' => 'atelie-terracota-eventos',
                'business_name' => 'Ateliê Terracota Eventos',
                'categories' => ['decoracao', 'espaco'],
                'city' => 'São Paulo',
                'state' => 'SP',
                'whatsapp' => '(11) 98888-7777',
                'instagram' => '@atelieterra',
                'description' => 'Decoração autoral e espaço integrado em tons terracota e areia para cerimônias memoráveis.',
                'cover_image_url' => 'https://images.unsplash.com/photo-1519225421980-715cb0215aed?auto=format&fit=crop&w=900&q=80',
                'preferred_contact_channel' => 'whatsapp',
                'service_regions' => ['sao-paulo-e-grande-sp', 'campinas-e-regiao', 'litoral-norte-sp'],
                'serves_nationwide' => true,
                'is_regional_highlight' => true,
                'highlight_expires_at' => now()->addMonth(),
                'has_paid_portfolio' => true,
                'portfolio_expires_at' => now()->addMonth(),
                'instagram_last_synced_at' => now()->subHours(4),
            ],
            [
                'email' => 'contato@olharterracota.com.br',
                'slug' => 'olhar-terracota-fotografia',
                'business_name' => 'Olhar Terracota Fotografia',
                'categories' => ['fotografia'],
                'city' => 'São Paulo',
                'state' => 'SP',
                'whatsapp' => '(11) 96543-2109',
                'instagram' => '@olharterracota',
                'description' => 'Fotografia documental e editorial com luz natural para casamentos intimistas e ao ar livre.',
                'cover_image_url' => 'https://images.unsplash.com/photo-1511285560929-80b456fea0bc?auto=format&fit=crop&w=900&q=80',
                'preferred_contact_channel' => 'instagram',
                'service_regions' => ['sao-paulo-e-grande-sp', 'vale-do-paraiba-e-mantiqueira'],
                'is_regional_highlight' => true,
                'highlight_expires_at' => now()->addDays(45),
                'has_paid_portfolio' => true,
                'portfolio_expires_at' => now()->addMonth(),
                'instagram_last_synced_at' => now()->subHours(6),
            ],
            [
                'email' => 'mariana@cerimonial.com.br',
                'slug' => 'mariana-costa-cerimonial',
                'business_name' => 'Mariana Costa Cerimonial',
                'categories' => ['cerimonialista'],
                'city' => 'São Paulo',
                'state' => 'SP',
                'whatsapp' => '(11) 97345-6789',
                'instagram' => '@marianacostacerimonial',
                'description' => 'Assessoria completa e cerimonial do dia com cronograma detalhado e gestão tranquila de fornecedores.',
                'cover_image_url' => 'https://images.unsplash.com/photo-1522673607200-164d1b6ce486?auto=format&fit=crop&w=900&q=80',
                'preferred_contact_channel' => 'whatsapp',
                'is_regional_highlight' => true,
                'highlight_expires_at' => now()->addDays(25),
                'has_paid_portfolio' => false,
                'portfolio_expires_at' => null,
            ],
            [
                'email' => 'contato@espacojardimpaulista.com.br',
                'slug' => 'espaco-jardim-paulista',
                'business_name' => 'Espaço Jardim Paulista',
                'categories' => ['espaco'],
                'city' => 'São Paulo',
                'state' => 'SP',
                'whatsapp' => '(11) 99123-4567',
                'instagram' => '@espacojardimpaulista',
                'description' => 'Casarão histórico cercado por jardins centenários, perfeito para cerimônias ao pôr do sol na capital.',
                'cover_image_url' => 'https://images.unsplash.com/photo-1519167758481-83f550bb49b3?auto=format&fit=crop&w=900&q=80',
                'preferred_contact_channel' => 'whatsapp',
                'is_regional_highlight' => true,
                'highlight_expires_at' => now()->subDays(5),
                'has_paid_portfolio' => true,
                'portfolio_expires_at' => now()->addDays(20),
                'instagram_last_synced_at' => now()->subDay(),
            ],
            [
                'email' => 'atelier@saboresdaestacao.com.br',
                'slug' => 'sabores-da-estacao-buffet',
                'business_name' => 'Sabores da Estação Buffet',
                'categories' => ['buffet'],
                'city' => 'São Paulo',
                'state' => 'SP',
                'whatsapp' => '(11) 98111-2233',
                'instagram' => null,
                'preferred_contact_channel' => 'whatsapp',
                'description' => 'Gastronomia afetiva sazonal com ilhas artesanais, menu degustação e equipe completa de salão.',
                'cover_image_url' => 'https://images.unsplash.com/photo-1555244162-803834f70033?auto=format&fit=crop&w=900&q=80',
                'is_regional_highlight' => false,
                'highlight_expires_at' => null,
                'has_paid_portfolio' => false,
                'portfolio_expires_at' => null,
            ],
            [
                'email' => 'beleza@camilaoliveira.com.br',
                'slug' => 'camila-oliveira-beleza-noiva',
                'business_name' => 'Camila Oliveira Beleza Noiva',
                'categories' => ['maquiagem', 'penteado'],
                'city' => 'São Paulo',
                'state' => 'SP',
                'whatsapp' => '(11) 97222-3344',
                'instagram' => '@camilaoliveiranoivas',
                'description' => 'Maquiagem glow de longa duração e penteados orgânicos pensados para valorizar a identidade da noiva.',
                'cover_image_url' => 'https://images.unsplash.com/photo-1522335789203-aabd1fc54bc9?auto=format&fit=crop&w=900&q=80',
                'preferred_contact_channel' => 'instagram',
                'is_regional_highlight' => false,
                'highlight_expires_at' => null,
                'has_paid_portfolio' => true,
                'portfolio_expires_at' => now()->subDays(3),
            ],
            [
                'email' => 'som@acusticavinil.com.br',
                'slug' => 'acustica-e-vinil-dj',
                'business_name' => 'Acústica & Vinil DJ',
                'categories' => ['musica', 'outros'],
                'city' => 'São Paulo',
                'state' => 'SP',
                'whatsapp' => '(11) 96333-4455',
                'instagram' => '@acusticavinil',
                'description' => 'Sonorização para cerimônia, sax ao vivo no coquetel e pista animada com curadoria personalizada.',
                'cover_image_url' => 'https://images.unsplash.com/photo-1470225620780-dba8ba36b745?auto=format&fit=crop&w=900&q=80',
                'preferred_contact_channel' => 'whatsapp',
                'is_regional_highlight' => false,
                'highlight_expires_at' => null,
                'has_paid_portfolio' => false,
                'portfolio_expires_at' => null,
            ],
            [
                'email' => 'fazenda@villasolcampinas.com.br',
                'slug' => 'villa-do-sol-eventos',
                'business_name' => 'Villa do Sol Eventos',
                'categories' => ['espaco', 'decoracao'],
                'city' => 'Campinas',
                'state' => 'SP',
                'whatsapp' => '(19) 99201-5566',
                'instagram' => '@villadosolcampinas',
                'description' => 'Fazenda boutique no interior paulista com capela envidraçada, bosque e projetos florais próprios.',
                'cover_image_url' => 'https://images.unsplash.com/photo-1464366400600-7168b8af9bc3?auto=format&fit=crop&w=900&q=80',
                'preferred_contact_channel' => 'whatsapp',
                'service_regions' => ['campinas-e-regiao', 'jundiai-e-regiao-bragantina'],
                'is_regional_highlight' => true,
                'highlight_expires_at' => now()->addMonth(),
                'has_paid_portfolio' => true,
                'portfolio_expires_at' => now()->addMonth(),
                'instagram_last_synced_at' => now()->subHours(8),
            ],
            [
                'email' => 'lentes@horadourada.com.br',
                'slug' => 'hora-dourada-filmes-e-fotos',
                'business_name' => 'Hora Dourada Filmes & Fotos',
                'categories' => ['fotografia'],
                'city' => 'Campinas',
                'state' => 'SP',
                'whatsapp' => '(19) 99302-6677',
                'instagram' => '@horadouradafilmes',
                'description' => 'Cobertura fotográfica e filme de casamento com narrativa sensível no interior de São Paulo.',
                'cover_image_url' => 'https://images.unsplash.com/photo-1537633552985-df8429e8048b?auto=format&fit=crop&w=900&q=80',
                'preferred_contact_channel' => 'instagram',
                'is_regional_highlight' => false,
                'highlight_expires_at' => null,
                'has_paid_portfolio' => false,
                'portfolio_expires_at' => null,
            ],
            [
                'email' => 'gastronomia@mesaafetiva.com.br',
                'slug' => 'mesa-afetiva-gastronomia',
                'business_name' => 'Mesa Afetiva Gastronomia',
                'categories' => ['buffet'],
                'city' => 'Campinas',
                'state' => 'SP',
                'whatsapp' => '(19) 99403-7788',
                'instagram' => '@mesaafetiva',
                'description' => 'Banquetes empratados e mesas de antepastos para casamentos no campo com ingredientes locais.',
                'cover_image_url' => 'https://images.unsplash.com/photo-1414235077428-338989a2e8c0?auto=format&fit=crop&w=900&q=80',
                'preferred_contact_channel' => 'whatsapp',
                'is_regional_highlight' => false,
                'highlight_expires_at' => null,
                'has_paid_portfolio' => false,
                'portfolio_expires_at' => null,
            ],
            [
                'email' => 'cerimonial@cariocavotos.com.br',
                'slug' => 'carioca-votos-assessoria',
                'business_name' => 'Carioca Votos Assessoria',
                'categories' => ['cerimonialista', 'decoracao'],
                'city' => 'Rio de Janeiro',
                'state' => 'RJ',
                'whatsapp' => '(21) 99504-8899',
                'instagram' => '@cariocavotos',
                'description' => 'Produção e cerimonial sob medida para casamentos na praia, serra e casarões cariocas.',
                'cover_image_url' => 'https://images.unsplash.com/photo-1519741497674-611481863552?auto=format&fit=crop&w=900&q=80',
                'preferred_contact_channel' => 'whatsapp',
                'service_regions' => ['rio-de-janeiro-e-niteroi', 'serra-fluminense', 'regiao-dos-lagos-rj'],
                'is_regional_highlight' => true,
                'highlight_expires_at' => now()->addDays(35),
                'has_paid_portfolio' => true,
                'portfolio_expires_at' => now()->addMonth(),
                'instagram_last_synced_at' => now()->subHours(12),
            ],
            [
                'email' => 'papelaria@tracosdealgodao.com.br',
                'slug' => 'tracos-de-algodao-papelaria',
                'business_name' => 'Traços de Algodão Papelaria',
                'categories' => ['outros'],
                'city' => 'Rio de Janeiro',
                'state' => 'RJ',
                'whatsapp' => null,
                'instagram' => '@tracosdealgodao',
                'preferred_contact_channel' => 'instagram',
                'description' => 'Convites em papel algodão, lacres de cera personalizados, menus e papelaria de mesa.',
                'cover_image_url' => 'https://images.unsplash.com/photo-1607190074257-dd4b7af0309f?auto=format&fit=crop&w=900&q=80',
                'is_regional_highlight' => false,
                'highlight_expires_at' => null,
                'has_paid_portfolio' => false,
                'portfolio_expires_at' => null,
            ],
        ];
    }

    /**
     * @param  array<string, VendorProfile>  $profilesBySlug
     */
    private function seedPortfolioItems(array $profilesBySlug): void
    {
        $catalog = [
            'atelie-terracota-eventos' => [
                [
                    'media_id' => 'seed_ig_terracota_01',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                    'media_url' => 'https://images.unsplash.com/photo-1519225421980-715cb0215aed?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Mesa dos noivos em paleta terracota, velas altas e folhagens secas.',
                    'display_order' => 1,
                    'is_visible' => true,
                    'days_ago' => 3,
                ],
                [
                    'media_id' => 'seed_ig_terracota_02',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_CAROUSEL_ALBUM,
                    'media_url' => 'https://images.unsplash.com/photo-1478146896981-b80fe463b330?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Detalhes da cerimônia ao pôr do sol com arco floral assimétrico.',
                    'display_order' => 2,
                    'is_visible' => true,
                    'days_ago' => 7,
                ],
                [
                    'media_id' => 'seed_ig_terracota_03',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_VIDEO,
                    'media_url' => 'https://images.unsplash.com/photo-1520854221256-17451cc331bf?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => 'https://images.unsplash.com/photo-1520854221256-17451cc331bf?auto=format&fit=crop&w=900&q=80',
                    'caption' => 'Tour pela montagem completa do salão antes da chegada dos convidados.',
                    'display_order' => 3,
                    'is_visible' => true,
                    'days_ago' => 12,
                ],
                [
                    'media_id' => 'seed_ig_terracota_04',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                    'media_url' => 'https://images.unsplash.com/photo-1511795409834-ef04bbd61622?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Bastidores da montagem floral — item oculto do portfólio público.',
                    'display_order' => 4,
                    'is_visible' => false,
                    'days_ago' => 18,
                ],
            ],
            'olhar-terracota-fotografia' => [
                [
                    'media_id' => 'seed_ig_olhar_01',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                    'media_url' => 'https://images.unsplash.com/photo-1511285560929-80b456fea0bc?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Retrato golden hour logo após o sim no altar.',
                    'display_order' => 1,
                    'is_visible' => true,
                    'days_ago' => 2,
                ],
                [
                    'media_id' => 'seed_ig_olhar_02',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_CAROUSEL_ALBUM,
                    'media_url' => 'https://images.unsplash.com/photo-1529634806980-85c3dd6d34ac?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Pré-wedding intimista com luz natural e movimento.',
                    'display_order' => 2,
                    'is_visible' => true,
                    'days_ago' => 9,
                ],
                [
                    'media_id' => 'seed_ig_olhar_03',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                    'media_url' => 'https://images.unsplash.com/photo-1519741497674-611481863552?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Saída dos noivos sob chuva de pétalas.',
                    'display_order' => 3,
                    'is_visible' => true,
                    'days_ago' => 15,
                ],
            ],
            'espaco-jardim-paulista' => [
                [
                    'media_id' => 'seed_ig_jardim_01',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                    'media_url' => 'https://images.unsplash.com/photo-1519167758481-83f550bb49b3?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Salão principal integrado ao jardim de inverno.',
                    'display_order' => 1,
                    'is_visible' => true,
                    'days_ago' => 4,
                ],
                [
                    'media_id' => 'seed_ig_jardim_02',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                    'media_url' => 'https://images.unsplash.com/photo-1464366400600-7168b8af9bc3?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Cerimônia ao ar livre sob o pergolado iluminado.',
                    'display_order' => 2,
                    'is_visible' => true,
                    'days_ago' => 11,
                ],
                [
                    'media_id' => 'seed_ig_jardim_03',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_CAROUSEL_ALBUM,
                    'media_url' => 'https://images.unsplash.com/photo-1505236858219-8359eb29e329?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Recepção noturna com varal de luzes.',
                    'display_order' => 3,
                    'is_visible' => true,
                    'days_ago' => 20,
                ],
            ],
            'camila-oliveira-beleza-noiva' => [
                [
                    'media_id' => 'seed_ig_camila_01',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                    'media_url' => 'https://images.unsplash.com/photo-1522335789203-aabd1fc54bc9?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Pele iluminada e coque baixo desconstruído.',
                    'display_order' => 1,
                    'is_visible' => true,
                    'days_ago' => 14,
                ],
                [
                    'media_id' => 'seed_ig_camila_02',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                    'media_url' => 'https://images.unsplash.com/photo-1487412947147-5cebf100ffc2?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Teste de maquiagem e penteado no ateliê.',
                    'display_order' => 2,
                    'is_visible' => true,
                    'days_ago' => 25,
                ],
            ],
            'villa-do-sol-eventos' => [
                [
                    'media_id' => 'seed_ig_villasol_01',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                    'media_url' => 'https://images.unsplash.com/photo-1464366400600-7168b8af9bc3?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Cerimônia no bosque ao final da tarde em Campinas.',
                    'display_order' => 1,
                    'is_visible' => true,
                    'days_ago' => 5,
                ],
                [
                    'media_id' => 'seed_ig_villasol_02',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_VIDEO,
                    'media_url' => 'https://images.unsplash.com/photo-1519225421980-715cb0215aed?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => 'https://images.unsplash.com/photo-1519225421980-715cb0215aed?auto=format&fit=crop&w=900&q=80',
                    'caption' => 'Vista aérea da capela envidraçada e jardim.',
                    'display_order' => 2,
                    'is_visible' => true,
                    'days_ago' => 10,
                ],
                [
                    'media_id' => 'seed_ig_villasol_03',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                    'media_url' => 'https://images.unsplash.com/photo-1511795409834-ef04bbd61622?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Mesa comunitária com arranjos botânicos.',
                    'display_order' => 3,
                    'is_visible' => true,
                    'days_ago' => 16,
                ],
            ],
            'carioca-votos-assessoria' => [
                [
                    'media_id' => 'seed_ig_carioca_01',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                    'media_url' => 'https://images.unsplash.com/photo-1519741497674-611481863552?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Cerimônia pé na areia com altar minimalista.',
                    'display_order' => 1,
                    'is_visible' => true,
                    'days_ago' => 6,
                ],
                [
                    'media_id' => 'seed_ig_carioca_02',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_CAROUSEL_ALBUM,
                    'media_url' => 'https://images.unsplash.com/photo-1522673607200-164d1b6ce486?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Alinhamento de cortejo e recepção no Jardim Botânico.',
                    'display_order' => 2,
                    'is_visible' => true,
                    'days_ago' => 13,
                ],
                [
                    'media_id' => 'seed_ig_carioca_03',
                    'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                    'media_url' => 'https://images.unsplash.com/photo-1478146896981-b80fe463b330?auto=format&fit=crop&w=900&q=80',
                    'thumbnail_url' => null,
                    'caption' => 'Iluminação cênica para jantar sob as árvores.',
                    'display_order' => 3,
                    'is_visible' => true,
                    'days_ago' => 19,
                ],
            ],
        ];

        foreach ($catalog as $slug => $items) {
            $profile = $profilesBySlug[$slug] ?? null;

            if ($profile === null) {
                continue;
            }

            foreach ($items as $item) {
                VendorPortfolioItem::query()->firstOrCreate(
                    [
                        'vendor_profile_id' => $profile->id,
                        'instagram_media_id' => $item['media_id'],
                    ],
                    [
                        'source' => VendorPortfolioItem::SOURCE_INSTAGRAM,
                        'media_type' => $item['media_type'],
                        'media_url' => $item['media_url'],
                        'thumbnail_url' => $item['thumbnail_url'],
                        'permalink' => "https://www.instagram.com/p/{$item['media_id']}/",
                        'caption' => $item['caption'],
                        'display_order' => $item['display_order'],
                        'is_visible' => $item['is_visible'],
                        'published_at' => now()->subDays($item['days_ago']),
                    ],
                );
            }
        }
    }

    /**
     * @param  array<string, VendorProfile>  $profilesBySlug
     */
    private function seedBlockedDates(array $profilesBySlug): void
    {
        $baseMonth = now()->startOfMonth();

        $catalog = [
            'atelie-terracota-eventos' => [
                [
                    'blocked_date' => $baseMonth->copy()->addMonths(1)->day(12)->toDateString(),
                    'block_type' => VendorBlockedDate::TYPE_EVENTO_EXTERNO,
                    'reason' => 'Evento corporativo fechado fora da plataforma',
                    'notes' => 'Montagem o dia inteiro no Brooklin.',
                ],
                [
                    'blocked_date' => $baseMonth->copy()->addMonths(2)->day(8)->toDateString(),
                    'block_type' => VendorBlockedDate::TYPE_PESSOAL,
                    'reason' => 'Viagem de imersão floral da equipe',
                    'notes' => 'Retorno no domingo à noite.',
                ],
                [
                    'blocked_date' => $baseMonth->copy()->addMonths(3)->day(19)->toDateString(),
                    'block_type' => VendorBlockedDate::TYPE_INDISPONIVEL,
                    'reason' => 'Data reservada para manutenção do acervo',
                    'notes' => null,
                ],
            ],
            'olhar-terracota-fotografia' => [
                [
                    'blocked_date' => $baseMonth->copy()->addMonths(1)->day(18)->toDateString(),
                    'block_type' => VendorBlockedDate::TYPE_EVENTO_EXTERNO,
                    'reason' => 'Destination wedding em Ilhabela',
                    'notes' => 'Equipe completa deslocada para o litoral norte.',
                ],
                [
                    'blocked_date' => $baseMonth->copy()->addMonths(2)->day(24)->toDateString(),
                    'block_type' => VendorBlockedDate::TYPE_INDISPONIVEL,
                    'reason' => 'Data já comprometida na agenda',
                    'notes' => null,
                ],
            ],
            'villa-do-sol-eventos' => [
                [
                    'blocked_date' => $baseMonth->copy()->addMonths(1)->day(22)->toDateString(),
                    'block_type' => VendorBlockedDate::TYPE_EVENTO_EXTERNO,
                    'reason' => 'Evento particular de bodas',
                    'notes' => null,
                ],
                [
                    'blocked_date' => $baseMonth->copy()->addMonths(2)->day(14)->toDateString(),
                    'block_type' => VendorBlockedDate::TYPE_PESSOAL,
                    'reason' => 'Recesso programado da administração',
                    'notes' => null,
                ],
            ],
            'carioca-votos-assessoria' => [
                [
                    'blocked_date' => $baseMonth->copy()->addMonths(1)->day(15)->toDateString(),
                    'block_type' => VendorBlockedDate::TYPE_EVENTO_EXTERNO,
                    'reason' => 'Casamento em Búzios (cliente direto)',
                    'notes' => null,
                ],
                [
                    'blocked_date' => $baseMonth->copy()->addMonths(3)->day(6)->toDateString(),
                    'block_type' => VendorBlockedDate::TYPE_INDISPONIVEL,
                    'reason' => 'Agenda encerrada para este fim de semana',
                    'notes' => null,
                ],
            ],
        ];

        foreach ($catalog as $slug => $dates) {
            $profile = $profilesBySlug[$slug] ?? null;

            if ($profile === null) {
                continue;
            }

            foreach ($dates as $dateData) {
                VendorBlockedDate::query()->firstOrCreate(
                    [
                        'vendor_profile_id' => $profile->id,
                        'blocked_date' => $dateData['blocked_date'],
                    ],
                    [
                        'block_type' => $dateData['block_type'],
                        'reason' => $dateData['reason'],
                        'notes' => $dateData['notes'],
                    ],
                );
            }
        }
    }

    /**
     * @param  array<string, VendorProfile>  $profilesBySlug
     */
    private function seedManualScheduleEntries(array $profilesBySlug): void
    {
        $baseMonth = now()->startOfMonth();

        $catalog = [
            'atelie-terracota-eventos' => [
                [
                    'couple_names' => 'Marina & Felipe',
                    'vendor_name' => 'Ateliê Terracota Eventos',
                    'category' => 'decoracao',
                    'event_date' => $baseMonth->copy()->addMonths(2)->day(20)->toDateString(),
                    'event_city' => 'São Paulo - SP',
                    'event_venue' => 'Fazenda Vila Rica',
                    'contact_name' => 'Marina Duarte',
                    'contact_phone' => '(11) 98765-4321',
                    'contact_email' => 'marina.duarte@exemplo.com.br',
                    'estimated_amount' => 13000.00,
                    'contracted_amount' => 12800.00,
                    'paid_amount' => 6400.00,
                    'status' => WeddingVendor::STATUS_CONTRACTED,
                    'notes' => 'Projeto floral completo com corredor de flores brancas e terracota.',
                ],
                [
                    'couple_names' => 'Larissa & Bruno',
                    'vendor_name' => 'Ateliê Terracota Eventos',
                    'category' => 'espaco',
                    'event_date' => $baseMonth->copy()->addMonths(4)->day(11)->toDateString(),
                    'event_city' => 'São Paulo - SP',
                    'event_venue' => 'Ateliê Terracota — Jardim Principal',
                    'contact_name' => 'Bruno Andrade',
                    'contact_phone' => '(11) 97654-3210',
                    'contact_email' => 'bruno.andrade@exemplo.com.br',
                    'estimated_amount' => 15000.00,
                    'contracted_amount' => 0.00,
                    'paid_amount' => 0.00,
                    'status' => WeddingVendor::STATUS_QUOTING,
                    'notes' => 'Visita técnica agendada para avaliação de iluminação e mobiliário.',
                ],
            ],
            'olhar-terracota-fotografia' => [
                [
                    'couple_names' => 'Helena & Gustavo',
                    'vendor_name' => 'Olhar Terracota Fotografia',
                    'category' => 'fotografia',
                    'event_date' => $baseMonth->copy()->addMonths(3)->day(25)->toDateString(),
                    'event_city' => 'Campos do Jordão - SP',
                    'event_venue' => 'Casa da Montanha',
                    'contact_name' => 'Helena Costa',
                    'contact_phone' => '(11) 99876-5432',
                    'contact_email' => 'helena.costa@exemplo.com.br',
                    'estimated_amount' => 8200.00,
                    'contracted_amount' => 8200.00,
                    'paid_amount' => 8200.00,
                    'status' => WeddingVendor::STATUS_PAID,
                    'notes' => 'Pacote completo com dois fotógrafos e álbum impresso em linho.',
                ],
            ],
        ];

        foreach ($catalog as $slug => $entries) {
            $profile = $profilesBySlug[$slug] ?? null;

            if ($profile === null) {
                continue;
            }

            foreach ($entries as $entry) {
                WeddingVendor::query()->firstOrCreate(
                    [
                        'vendor_profile_id' => $profile->id,
                        'wedding_id' => null,
                        'couple_names' => $entry['couple_names'],
                    ],
                    [
                        ...$entry,
                        'created_by_side' => WeddingVendor::SIDE_VENDOR,
                        'invite_token' => WeddingVendor::generateUniqueInviteToken(),
                    ],
                );
            }
        }
    }

    /**
     * @param  array<string, VendorProfile>  $profilesBySlug
     */
    private function seedBannerCycles(array $profilesBySlug, PlatformSetting $settings): void
    {
        $maxSlots = min((int) $settings->banner_max_slots, BannerCycle::HARD_MAX_SLOTS);
        $durationMonths = max(1, (int) $settings->banner_cycle_months);

        $cyclesCatalog = [
            [
                'region_slug' => 'sao-paulo-e-grande-sp',
                'state' => 'SP',
                'city' => 'São Paulo',
                'title' => 'Ciclo Bimestral • São Paulo e Grande SP',
                'submissions' => [
                    'atelie-terracota-eventos' => [
                        'headline' => 'Decoração autoral em tons terracota e areia',
                        'banner_image_url' => 'https://images.unsplash.com/photo-1519225421980-715cb0215aed?auto=format&fit=crop&w=1200&q=80',
                        'status' => BannerSubmission::STATUS_ACTIVE,
                        'slot_number' => 1,
                        'paid_days_ago' => 5,
                    ],
                    'olhar-terracota-fotografia' => [
                        'headline' => 'Fotografia documental com luz natural para o seu grande dia',
                        'banner_image_url' => 'https://images.unsplash.com/photo-1511285560929-80b456fea0bc?auto=format&fit=crop&w=1200&q=80',
                        'status' => BannerSubmission::STATUS_ACTIVE,
                        'slot_number' => 2,
                        'paid_days_ago' => 4,
                    ],
                    'mariana-costa-cerimonial' => [
                        'headline' => 'Assessoria completa e cronograma tranquilo para casais',
                        'banner_image_url' => 'https://images.unsplash.com/photo-1522673607200-164d1b6ce486?auto=format&fit=crop&w=1200&q=80',
                        'status' => BannerSubmission::STATUS_ACTIVE,
                        'slot_number' => 3,
                        'paid_days_ago' => 2,
                    ],
                    'espaco-jardim-paulista' => [
                        'headline' => 'Cerimônias ao pôr do sol em jardim histórico na capital',
                        'banner_image_url' => 'https://images.unsplash.com/photo-1519167758481-83f550bb49b3?auto=format&fit=crop&w=1200&q=80',
                        'status' => BannerSubmission::STATUS_PENDING,
                        'slot_number' => null,
                        'paid_days_ago' => null,
                    ],
                    'sabores-da-estacao-buffet' => [
                        'headline' => 'Gastronomia sazonal com menu degustação exclusivo',
                        'banner_image_url' => 'https://images.unsplash.com/photo-1555244162-803834f70033?auto=format&fit=crop&w=1200&q=80',
                        'status' => BannerSubmission::STATUS_WAITLIST,
                        'slot_number' => null,
                        'paid_days_ago' => null,
                    ],
                    'acustica-e-vinil-dj' => [
                        'headline' => 'Trilha sonora personalizada da cerimônia à pista',
                        'banner_image_url' => null,
                        'status' => BannerSubmission::STATUS_REJECTED,
                        'slot_number' => null,
                        'paid_days_ago' => null,
                    ],
                ],
            ],
            [
                'region_slug' => 'campinas-e-regiao',
                'state' => 'SP',
                'city' => 'Campinas',
                'title' => 'Ciclo Bimestral • Campinas e Região',
                'submissions' => [
                    'villa-do-sol-eventos' => [
                        'headline' => 'Casamentos no campo com capela envidraçada em Campinas',
                        'banner_image_url' => 'https://images.unsplash.com/photo-1464366400600-7168b8af9bc3?auto=format&fit=crop&w=1200&q=80',
                        'status' => BannerSubmission::STATUS_ACTIVE,
                        'slot_number' => 1,
                        'paid_days_ago' => 3,
                    ],
                    'hora-dourada-filmes-e-fotos' => [
                        'headline' => 'Filmes e fotografia autoral no interior paulista',
                        'banner_image_url' => 'https://images.unsplash.com/photo-1537633552985-df8429e8048b?auto=format&fit=crop&w=1200&q=80',
                        'status' => BannerSubmission::STATUS_ACTIVE,
                        'slot_number' => 2,
                        'paid_days_ago' => 1,
                    ],
                    'mesa-afetiva-gastronomia' => [
                        'headline' => 'Banquetes empratados e ilhas artesanais para eventos no campo',
                        'banner_image_url' => 'https://images.unsplash.com/photo-1414235077428-338989a2e8c0?auto=format&fit=crop&w=1200&q=80',
                        'status' => BannerSubmission::STATUS_PENDING,
                        'slot_number' => null,
                        'paid_days_ago' => null,
                    ],
                ],
            ],
        ];

        foreach ($cyclesCatalog as $cycleData) {
            $cycle = BannerCycle::query()->firstOrCreate(
                [
                    'region_slug' => $cycleData['region_slug'],
                    'title' => $cycleData['title'],
                ],
                [
                    'state' => $cycleData['state'],
                    'city' => $cycleData['city'],
                    'duration_months' => $durationMonths,
                    'max_slots' => $maxSlots,
                    'price' => $settings->banner_cycle_price,
                    'starts_at' => now()->startOfDay(),
                    'ends_at' => now()->addMonths($durationMonths)->endOfDay(),
                    'is_active' => true,
                ],
            );

            foreach ($cycleData['submissions'] as $slug => $submissionData) {
                $profile = $profilesBySlug[$slug] ?? null;

                if ($profile === null) {
                    continue;
                }

                BannerSubmission::query()->firstOrCreate(
                    [
                        'banner_cycle_id' => $cycle->id,
                        'vendor_profile_id' => $profile->id,
                    ],
                    [
                        'headline' => $submissionData['headline'],
                        'banner_image_url' => $submissionData['banner_image_url'],
                        'cta_link' => route('showcase.show', $profile->slug),
                        'status' => $submissionData['status'],
                        'slot_number' => $submissionData['slot_number'],
                        'paid_at' => $submissionData['paid_days_ago'] !== null
                            ? now()->subDays($submissionData['paid_days_ago'])
                            : null,
                    ],
                );
            }
        }
    }
}
