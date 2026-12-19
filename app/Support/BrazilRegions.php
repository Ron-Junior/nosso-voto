<?php

namespace App\Support;

use Illuminate\Support\Str;

class BrazilRegions
{
    /**
     * Curated Brazilian wedding regions/hubs with their covered states and mapped cities.
     *
     * Stateless constant catalog — 100% safe for Laravel Octane workers and zero-seed tests.
     *
     * @var array<string, array{
     *     slug: string,
     *     name: string,
     *     states: list<string>,
     *     macro_label: string,
     *     cities: list<string>,
     * }>
     */
    private const REGIONS = [
        // Norte
        'rio-branco-e-acre' => [
            'slug' => 'rio-branco-e-acre',
            'name' => 'Rio Branco e Acre',
            'states' => ['AC'],
            'macro_label' => 'Norte • AC',
            'cities' => ['Rio Branco', 'Cruzeiro do Sul', 'Sena Madureira', 'Tarauacá'],
        ],
        'macapa-e-amapa' => [
            'slug' => 'macapa-e-amapa',
            'name' => 'Macapá e Amapá',
            'states' => ['AP'],
            'macro_label' => 'Norte • AP',
            'cities' => ['Macapá', 'Santana', 'Oiapoque'],
        ],
        'manaus-e-amazonas' => [
            'slug' => 'manaus-e-amazonas',
            'name' => 'Manaus e Amazonas',
            'states' => ['AM'],
            'macro_label' => 'Norte • AM',
            'cities' => ['Manaus', 'Itacoatiara', 'Manacapuru', 'Parintins', 'Presidente Figueiredo'],
        ],
        'belem-e-para' => [
            'slug' => 'belem-e-para',
            'name' => 'Belém e Região',
            'states' => ['PA'],
            'macro_label' => 'Norte • PA',
            'cities' => ['Belém', 'Ananindeua', 'Castanhal', 'Marabá'],
        ],
        'santarem-e-alter-do-chao' => [
            'slug' => 'santarem-e-alter-do-chao',
            'name' => 'Santarém e Alter do Chão',
            'states' => ['PA'],
            'macro_label' => 'Norte • PA',
            'cities' => ['Santarém', 'Alter do Chão'],
        ],
        'porto-velho-e-rondonia' => [
            'slug' => 'porto-velho-e-rondonia',
            'name' => 'Porto Velho e Rondônia',
            'states' => ['RO'],
            'macro_label' => 'Norte • RO',
            'cities' => ['Porto Velho', 'Ariquemes', 'Cacoal', 'Ji-Paraná', 'Vilhena'],
        ],
        'boa-vista-e-roraima' => [
            'slug' => 'boa-vista-e-roraima',
            'name' => 'Boa Vista e Roraima',
            'states' => ['RR'],
            'macro_label' => 'Norte • RR',
            'cities' => ['Boa Vista', 'Caracaraí', 'Rorainópolis'],
        ],
        'palmas-e-tocantins' => [
            'slug' => 'palmas-e-tocantins',
            'name' => 'Palmas e Tocantins',
            'states' => ['TO'],
            'macro_label' => 'Norte • TO',
            'cities' => ['Palmas', 'Araguaína', 'Gurupi', 'Porto Nacional', 'Jalapão'],
        ],

        // Nordeste
        'maceio-e-litoral-alagoano' => [
            'slug' => 'maceio-e-litoral-alagoano',
            'name' => 'Maceió e Litoral de Alagoas',
            'states' => ['AL'],
            'macro_label' => 'Nordeste • AL',
            'cities' => ['Maceió', 'Maragogi', 'São Miguel dos Milagres', 'Marechal Deodoro', 'Arapiraca', 'Penedo'],
        ],
        'salvador-e-litoral-norte-ba' => [
            'slug' => 'salvador-e-litoral-norte-ba',
            'name' => 'Salvador e Litoral Norte',
            'states' => ['BA'],
            'macro_label' => 'Nordeste • BA',
            'cities' => ['Salvador', 'Lauro de Freitas', 'Camaçari', 'Feira de Santana', 'Mata de São João', 'Praia do Forte'],
        ],
        'sul-da-bahia-trancoso-porto-seguro' => [
            'slug' => 'sul-da-bahia-trancoso-porto-seguro',
            'name' => 'Sul da Bahia (Trancoso e Porto Seguro)',
            'states' => ['BA'],
            'macro_label' => 'Nordeste • BA',
            'cities' => ['Porto Seguro', 'Trancoso', "Arraial d'Ajuda", 'Caraíva', 'Ilhéus', 'Itacaré', 'Morro de São Paulo'],
        ],
        'interior-da-bahia' => [
            'slug' => 'interior-da-bahia',
            'name' => 'Interior da Bahia e Chapada',
            'states' => ['BA'],
            'macro_label' => 'Nordeste • BA',
            'cities' => ['Vitória da Conquista', 'Barreiras', 'Lençóis'],
        ],
        'fortaleza-e-litoral-ce' => [
            'slug' => 'fortaleza-e-litoral-ce',
            'name' => 'Fortaleza e Litoral do Ceará',
            'states' => ['CE'],
            'macro_label' => 'Nordeste • CE',
            'cities' => ['Fortaleza', 'Aquiraz', 'Caucaia', 'Jijoca de Jericoacoara', 'Jericoacoara'],
        ],
        'interior-do-ceara' => [
            'slug' => 'interior-do-ceara',
            'name' => 'Interior do Ceará',
            'states' => ['CE'],
            'macro_label' => 'Nordeste • CE',
            'cities' => ['Juazeiro do Norte', 'Sobral'],
        ],
        'sao-luis-e-lencois-ma' => [
            'slug' => 'sao-luis-e-lencois-ma',
            'name' => 'São Luís e Lençóis Maranhenses',
            'states' => ['MA'],
            'macro_label' => 'Nordeste • MA',
            'cities' => ['São Luís', 'São José de Ribamar', 'Barreirinhas', 'Caxias', 'Imperatriz'],
        ],
        'joao-pessoa-e-litoral-pb' => [
            'slug' => 'joao-pessoa-e-litoral-pb',
            'name' => 'João Pessoa e Litoral da Paraíba',
            'states' => ['PB'],
            'macro_label' => 'Nordeste • PB',
            'cities' => ['João Pessoa', 'Cabedelo', 'Conde'],
        ],
        'campina-grande-e-interior-pb' => [
            'slug' => 'campina-grande-e-interior-pb',
            'name' => 'Campina Grande e Interior PB',
            'states' => ['PB'],
            'macro_label' => 'Nordeste • PB',
            'cities' => ['Campina Grande', 'Patos'],
        ],
        'recife-e-litoral-pe' => [
            'slug' => 'recife-e-litoral-pe',
            'name' => 'Recife e Litoral de Pernambuco',
            'states' => ['PE'],
            'macro_label' => 'Nordeste • PE',
            'cities' => ['Recife', 'Olinda', 'Jaboatão dos Guararapes', 'Ipojuca', 'Porto de Galinhas', 'Fernando de Noronha'],
        ],
        'agreste-pernambucano' => [
            'slug' => 'agreste-pernambucano',
            'name' => 'Agreste Pernambucano',
            'states' => ['PE'],
            'macro_label' => 'Nordeste • PE',
            'cities' => ['Caruaru'],
        ],
        'vale-do-sao-francisco' => [
            'slug' => 'vale-do-sao-francisco',
            'name' => 'Vale do São Francisco (PE/BA)',
            'states' => ['PE', 'BA'],
            'macro_label' => 'Nordeste • PE / BA',
            'cities' => ['Petrolina', 'Juazeiro'],
        ],
        'teresina-e-piaui' => [
            'slug' => 'teresina-e-piaui',
            'name' => 'Teresina e Piauí',
            'states' => ['PI'],
            'macro_label' => 'Nordeste • PI',
            'cities' => ['Teresina', 'Parnaíba', 'Luís Correia', 'Picos'],
        ],
        'natal-e-litoral-rn' => [
            'slug' => 'natal-e-litoral-rn',
            'name' => 'Natal e Litoral Potiguar',
            'states' => ['RN'],
            'macro_label' => 'Nordeste • RN',
            'cities' => ['Natal', 'Parnamirim', 'Pipa', 'Tibau do Sul', 'São Miguel do Gostoso', 'Mossoró'],
        ],
        'aracaju-e-sergipe' => [
            'slug' => 'aracaju-e-sergipe',
            'name' => 'Aracaju e Sergipe',
            'states' => ['SE'],
            'macro_label' => 'Nordeste • SE',
            'cities' => ['Aracaju', 'Nossa Senhora do Socorro', 'São Cristóvão', 'Itabaiana'],
        ],

        // Centro-Oeste
        'brasilia-e-entorno' => [
            'slug' => 'brasilia-e-entorno',
            'name' => 'Brasília e Entorno (DF/GO)',
            'states' => ['DF', 'GO'],
            'macro_label' => 'Centro-Oeste • DF / GO',
            'cities' => ['Brasília', 'Pirenópolis', 'Anápolis'],
        ],
        'goiania-e-goias' => [
            'slug' => 'goiania-e-goias',
            'name' => 'Goiânia e Interior de Goiás',
            'states' => ['GO'],
            'macro_label' => 'Centro-Oeste • GO',
            'cities' => ['Goiânia', 'Aparecida de Goiânia', 'Caldas Novas', 'Rio Verde'],
        ],
        'cuiaba-e-chapada-mt' => [
            'slug' => 'cuiaba-e-chapada-mt',
            'name' => 'Cuiabá e Chapada dos Guimarães',
            'states' => ['MT'],
            'macro_label' => 'Centro-Oeste • MT',
            'cities' => ['Cuiabá', 'Várzea Grande', 'Chapada dos Guimarães', 'Rondonópolis', 'Sinop'],
        ],
        'campo-grande-e-bonito-ms' => [
            'slug' => 'campo-grande-e-bonito-ms',
            'name' => 'Campo Grande e Bonito',
            'states' => ['MS'],
            'macro_label' => 'Centro-Oeste • MS',
            'cities' => ['Campo Grande', 'Bonito', 'Corumbá', 'Dourados', 'Três Lagoas'],
        ],

        // Sudeste — ES
        'vitoria-e-litoral-es' => [
            'slug' => 'vitoria-e-litoral-es',
            'name' => 'Vitória e Litoral Capixaba',
            'states' => ['ES'],
            'macro_label' => 'Sudeste • ES',
            'cities' => ['Vitória', 'Vila Velha', 'Serra', 'Cariacica', 'Guarapari', 'Linhares', 'Colatina', 'Cachoeiro de Itapemirim'],
        ],
        'montanhas-capixabas' => [
            'slug' => 'montanhas-capixabas',
            'name' => 'Montanhas Capixabas',
            'states' => ['ES'],
            'macro_label' => 'Sudeste • ES',
            'cities' => ['Domingos Martins', 'Pedra Azul'],
        ],

        // Sudeste — MG
        'belo-horizonte-e-regiao' => [
            'slug' => 'belo-horizonte-e-regiao',
            'name' => 'Belo Horizonte e Região',
            'states' => ['MG'],
            'macro_label' => 'Sudeste • MG',
            'cities' => ['Belo Horizonte', 'Nova Lima', 'Brumadinho', 'Betim', 'Contagem', 'Sete Lagoas', 'Divinópolis'],
        ],
        'cidades-historicas-mg' => [
            'slug' => 'cidades-historicas-mg',
            'name' => 'Cidades Históricas de Minas',
            'states' => ['MG'],
            'macro_label' => 'Sudeste • MG',
            'cities' => ['Ouro Preto', 'Mariana', 'Tiradentes', 'Diamantina', 'Lavras'],
        ],
        'triangulo-mineiro' => [
            'slug' => 'triangulo-mineiro',
            'name' => 'Triângulo Mineiro',
            'states' => ['MG'],
            'macro_label' => 'Sudeste • MG',
            'cities' => ['Uberlândia', 'Uberaba'],
        ],
        'zona-da-mata-e-vale-do-aco-mg' => [
            'slug' => 'zona-da-mata-e-vale-do-aco-mg',
            'name' => 'Juiz de Fora e Zona da Mata',
            'states' => ['MG'],
            'macro_label' => 'Sudeste • MG',
            'cities' => ['Juiz de Fora', 'Ipatinga', 'Governador Valadares', 'Montes Claros'],
        ],
        'sul-de-minas' => [
            'slug' => 'sul-de-minas',
            'name' => 'Sul de Minas',
            'states' => ['MG'],
            'macro_label' => 'Sudeste • MG',
            'cities' => ['Poços de Caldas', 'Pouso Alegre'],
        ],

        // Sudeste — RJ
        'rio-de-janeiro-e-niteroi' => [
            'slug' => 'rio-de-janeiro-e-niteroi',
            'name' => 'Rio de Janeiro e Niterói',
            'states' => ['RJ'],
            'macro_label' => 'Sudeste • RJ',
            'cities' => ['Rio de Janeiro', 'Niterói'],
        ],
        'serra-fluminense' => [
            'slug' => 'serra-fluminense',
            'name' => 'Região Serrana (RJ)',
            'states' => ['RJ'],
            'macro_label' => 'Sudeste • RJ',
            'cities' => ['Petrópolis', 'Itaipava', 'Teresópolis', 'Nova Friburgo'],
        ],
        'regiao-dos-lagos-rj' => [
            'slug' => 'regiao-dos-lagos-rj',
            'name' => 'Região dos Lagos (Búzios e Cabo Frio)',
            'states' => ['RJ'],
            'macro_label' => 'Sudeste • RJ',
            'cities' => ['Armação dos Búzios', 'Búzios', 'Cabo Frio', 'Arraial do Cabo'],
        ],
        'costa-verde-rj' => [
            'slug' => 'costa-verde-rj',
            'name' => 'Costa Verde (Angra e Paraty)',
            'states' => ['RJ'],
            'macro_label' => 'Sudeste • RJ',
            'cities' => ['Angra dos Reis', 'Paraty'],
        ],
        'norte-e-sul-fluminense' => [
            'slug' => 'norte-e-sul-fluminense',
            'name' => 'Interior do Rio de Janeiro',
            'states' => ['RJ'],
            'macro_label' => 'Sudeste • RJ',
            'cities' => ['Campos dos Goytacazes', 'Macaé', 'Volta Redonda'],
        ],

        // Sudeste — SP (e Interestadual SP/MG)
        'sao-paulo-e-grande-sp' => [
            'slug' => 'sao-paulo-e-grande-sp',
            'name' => 'São Paulo e Grande SP',
            'states' => ['SP'],
            'macro_label' => 'Sudeste • SP',
            'cities' => ['São Paulo', 'Guarulhos', 'Santo André', 'São Bernardo do Campo', 'São Caetano do Sul', 'Barueri', 'Cotia', 'Mogi das Cruzes', 'Osasco'],
        ],
        'campinas-e-regiao' => [
            'slug' => 'campinas-e-regiao',
            'name' => 'Campinas e Região',
            'states' => ['SP'],
            'macro_label' => 'Sudeste • SP',
            'cities' => ['Campinas', 'Indaiatuba', 'Vinhedo', 'Americana', 'Piracicaba', 'Águas de São Pedro', 'Valinhos', 'Holambra', 'Itatiba', 'Jaguariúna', 'Paulínia'],
        ],
        'jundiai-e-regiao-bragantina' => [
            'slug' => 'jundiai-e-regiao-bragantina',
            'name' => 'Jundiaí, Atibaia e Região',
            'states' => ['SP'],
            'macro_label' => 'Sudeste • SP',
            'cities' => ['Jundiaí', 'Atibaia', 'Bragança Paulista'],
        ],
        'sorocaba-e-itu' => [
            'slug' => 'sorocaba-e-itu',
            'name' => 'Sorocaba e Itu',
            'states' => ['SP'],
            'macro_label' => 'Sudeste • SP',
            'cities' => ['Sorocaba', 'Itu'],
        ],
        'vale-do-paraiba-e-mantiqueira' => [
            'slug' => 'vale-do-paraiba-e-mantiqueira',
            'name' => 'Vale do Paraíba e Serra da Mantiqueira',
            'states' => ['SP', 'MG'],
            'macro_label' => 'Sudeste • SP / MG',
            'cities' => ['São José dos Campos', 'Campos do Jordão', 'Monte Verde', 'Santo Antônio do Pinhal', 'São Bento do Sapucaí', 'Taubaté', 'Jacareí'],
        ],
        'litoral-norte-sp' => [
            'slug' => 'litoral-norte-sp',
            'name' => 'Litoral Norte SP (Ilhabela e Ubatuba)',
            'states' => ['SP'],
            'macro_label' => 'Sudeste • SP',
            'cities' => ['Ilhabela', 'São Sebastião', 'Ubatuba', 'Maresias', 'Caraguatatuba'],
        ],
        'baixada-santista' => [
            'slug' => 'baixada-santista',
            'name' => 'Baixada Santista',
            'states' => ['SP'],
            'macro_label' => 'Sudeste • SP',
            'cities' => ['Santos', 'Guarujá'],
        ],
        'ribeirao-preto-e-franca' => [
            'slug' => 'ribeirao-preto-e-franca',
            'name' => 'Ribeirão Preto e Região',
            'states' => ['SP'],
            'macro_label' => 'Sudeste • SP',
            'cities' => ['Ribeirão Preto', 'Franca', 'Araraquara', 'São Carlos'],
        ],
        'interior-oeste-paulista' => [
            'slug' => 'interior-oeste-paulista',
            'name' => 'Interior Paulista (Rio Preto, Bauru e Prudente)',
            'states' => ['SP'],
            'macro_label' => 'Sudeste • SP',
            'cities' => ['São José do Rio Preto', 'Bauru', 'Marília', 'Araçatuba', 'Presidente Prudente'],
        ],

        // Sul — PR
        'curitiba-e-litoral-pr' => [
            'slug' => 'curitiba-e-litoral-pr',
            'name' => 'Curitiba e Litoral do Paraná',
            'states' => ['PR'],
            'macro_label' => 'Sul • PR',
            'cities' => ['Curitiba', 'São José dos Pinhais', 'Morretes', 'Antonina', 'Ponta Grossa'],
        ],
        'norte-e-oeste-do-parana' => [
            'slug' => 'norte-e-oeste-do-parana',
            'name' => 'Londrina, Maringá e Oeste do PR',
            'states' => ['PR'],
            'macro_label' => 'Sul • PR',
            'cities' => ['Londrina', 'Maringá', 'Cascavel', 'Foz do Iguaçu'],
        ],

        // Sul — SC
        'florianopolis-e-litoral-sul-sc' => [
            'slug' => 'florianopolis-e-litoral-sul-sc',
            'name' => 'Florianópolis e Litoral Catarinense',
            'states' => ['SC'],
            'macro_label' => 'Sul • SC',
            'cities' => ['Florianópolis', 'São José', 'Governador Celso Ramos', 'Garopaba', 'Praia do Rosa', 'Criciúma'],
        ],
        'balneario-camboriu-e-vale-do-itajai' => [
            'slug' => 'balneario-camboriu-e-vale-do-itajai',
            'name' => 'Balneário Camboriú e Vale do Itajaí',
            'states' => ['SC'],
            'macro_label' => 'Sul • SC',
            'cities' => ['Balneário Camboriú', 'Itapema', 'Bombinhas', 'Itajaí', 'Blumenau', 'Joinville', 'Jaraguá do Sul'],
        ],
        'serra-e-oeste-catarinense' => [
            'slug' => 'serra-e-oeste-catarinense',
            'name' => 'Serra e Oeste Catarinense',
            'states' => ['SC'],
            'macro_label' => 'Sul • SC',
            'cities' => ['Lages', 'Urubici', 'Chapecó'],
        ],

        // Sul — RS
        'porto-alegre-e-metropolitana' => [
            'slug' => 'porto-alegre-e-metropolitana',
            'name' => 'Porto Alegre e Região Metropolitana',
            'states' => ['RS'],
            'macro_label' => 'Sul • RS',
            'cities' => ['Porto Alegre', 'Canoas', 'Gravataí', 'Novo Hamburgo', 'São Leopoldo', 'Torres'],
        ],
        'serra-gaucha' => [
            'slug' => 'serra-gaucha',
            'name' => 'Serra Gaúcha (Gramado e Bento Gonçalves)',
            'states' => ['RS'],
            'macro_label' => 'Sul • RS',
            'cities' => ['Gramado', 'Canela', 'Bento Gonçalves', 'Caxias do Sul'],
        ],
        'interior-gaucho' => [
            'slug' => 'interior-gaucho',
            'name' => 'Interior Gaúcho',
            'states' => ['RS'],
            'macro_label' => 'Sul • RS',
            'cities' => ['Pelotas', 'Santa Maria', 'Passo Fundo'],
        ],
    ];

    /**
     * Fallback region slug for each Brazilian state (UF).
     *
     * @var array<string, string>
     */
    private const DEFAULT_REGION_BY_STATE = [
        'AC' => 'rio-branco-e-acre',
        'AL' => 'maceio-e-litoral-alagoano',
        'AP' => 'macapa-e-amapa',
        'AM' => 'manaus-e-amazonas',
        'BA' => 'salvador-e-litoral-norte-ba',
        'CE' => 'fortaleza-e-litoral-ce',
        'DF' => 'brasilia-e-entorno',
        'ES' => 'vitoria-e-litoral-es',
        'GO' => 'goiania-e-goias',
        'MA' => 'sao-luis-e-lencois-ma',
        'MT' => 'cuiaba-e-chapada-mt',
        'MS' => 'campo-grande-e-bonito-ms',
        'MG' => 'belo-horizonte-e-regiao',
        'PA' => 'belem-e-para',
        'PB' => 'joao-pessoa-e-litoral-pb',
        'PR' => 'curitiba-e-litoral-pr',
        'PE' => 'recife-e-litoral-pe',
        'PI' => 'teresina-e-piaui',
        'RJ' => 'rio-de-janeiro-e-niteroi',
        'RN' => 'natal-e-litoral-rn',
        'RS' => 'porto-alegre-e-metropolitana',
        'RO' => 'porto-velho-e-rondonia',
        'RR' => 'boa-vista-e-roraima',
        'SC' => 'florianopolis-e-litoral-sul-sc',
        'SP' => 'sao-paulo-e-grande-sp',
        'SE' => 'aracaju-e-sergipe',
        'TO' => 'palmas-e-tocantins',
    ];

    /**
     * Return all curated wedding regions indexed by slug.
     *
     * @return array<string, array{
     *     slug: string,
     *     name: string,
     *     states: list<string>,
     *     macro_label: string,
     *     cities: list<string>,
     * }>
     */
    public static function all(): array
    {
        return self::REGIONS;
    }

    /**
     * Return all valid region slugs.
     *
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_keys(self::REGIONS);
    }

    /**
     * Return region display labels indexed by slug.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::REGIONS as $slug => $region) {
            $options[$slug] = $region['name'];
        }

        return $options;
    }

    /**
     * Return the region definition for the given slug, if valid.
     *
     * @return array{
     *     slug: string,
     *     name: string,
     *     states: list<string>,
     *     macro_label: string,
     *     cities: list<string>,
     * }|null
     */
    public static function find(?string $slug): ?array
    {
        if (blank($slug)) {
            return null;
        }

        $key = Str::lower(trim((string) $slug));

        return self::REGIONS[$key] ?? null;
    }

    /**
     * Return the human-readable name for a given region slug.
     */
    public static function name(?string $slug): ?string
    {
        return self::find($slug)['name'] ?? null;
    }

    /**
     * Check whether the given slug exists in the catalog.
     */
    public static function isValid(?string $slug): bool
    {
        return self::find($slug) !== null;
    }

    /**
     * Normalize text for case-insensitive and accent-insensitive comparisons.
     */
    public static function normalize(string $value): string
    {
        $ascii = Str::lower(Str::ascii(trim($value)));

        return (string) preg_replace('/\s+/', ' ', $ascii);
    }

    /**
     * Resolve a region slug from a city name (optionally constrained by state UF) or region name/slug.
     */
    public static function resolveRegionForCity(?string $city, ?string $state = null): ?string
    {
        if (blank($city)) {
            return null;
        }

        $normalizedCity = self::normalize((string) $city);
        $normalizedState = Str::upper(trim((string) $state));

        if ($normalizedCity === '') {
            return null;
        }

        // 1. Exact normalized city match within the given state UF
        if ($normalizedState !== '') {
            foreach (self::REGIONS as $slug => $region) {
                if (! in_array($normalizedState, $region['states'], true)) {
                    continue;
                }

                foreach ($region['cities'] as $mappedCity) {
                    if (self::normalize($mappedCity) === $normalizedCity) {
                        return $slug;
                    }
                }
            }
        }

        // 2. Exact normalized city match across any region
        foreach (self::REGIONS as $slug => $region) {
            foreach ($region['cities'] as $mappedCity) {
                if (self::normalize($mappedCity) === $normalizedCity) {
                    return $slug;
                }
            }
        }

        // 3. Direct match against region slug or normalized region name
        foreach (self::REGIONS as $slug => $region) {
            if (self::normalize($slug) === $normalizedCity || self::normalize($region['name']) === $normalizedCity) {
                return $slug;
            }
        }

        return null;
    }

    /**
     * Resolve the default region slug for a given Brazilian state (UF).
     */
    public static function resolveDefaultRegionForState(?string $state): ?string
    {
        $normalizedState = Str::upper(trim((string) $state));

        if ($normalizedState === '') {
            return null;
        }

        return self::DEFAULT_REGION_BY_STATE[$normalizedState] ?? null;
    }

    /**
     * Resolve a region slug from city/state, falling back to the state default region.
     */
    public static function resolveRegion(?string $city, ?string $state = null): ?string
    {
        return self::resolveRegionForCity($city, $state)
            ?? self::resolveDefaultRegionForState($state);
    }

    /**
     * Filter and deduplicate a list of region slugs against the valid catalog.
     *
     * @return list<string>
     */
    public static function sanitizeSlugs(mixed $slugs): array
    {
        if (! is_array($slugs)) {
            return [];
        }

        $clean = [];

        foreach ($slugs as $item) {
            if (! is_string($item)) {
                continue;
            }

            $normalized = Str::lower(trim($item));

            if (isset(self::REGIONS[$normalized]) && ! in_array($normalized, $clean, true)) {
                $clean[] = $normalized;
            }
        }

        return $clean;
    }
}
