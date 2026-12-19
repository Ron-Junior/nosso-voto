<?php

namespace Tests\Unit;

use App\Support\BrazilLocations;
use App\Support\BrazilRegions;
use Tests\TestCase;

class BrazilRegionsTest extends TestCase
{
    public function test_every_city_in_brazil_locations_resolves_to_a_valid_region(): void
    {
        $missing = [];

        foreach (BrazilLocations::allCitiesByState() as $uf => $cities) {
            foreach ($cities as $city) {
                $regionSlug = BrazilRegions::resolveRegionForCity($city, $uf);

                if ($regionSlug === null || ! BrazilRegions::isValid($regionSlug)) {
                    $missing[] = "{$uf}: {$city}";
                }
            }
        }

        $this->assertSame([], $missing, 'Every city in BrazilLocations must map to a valid BrazilRegions hub.');
    }

    public function test_every_brazilian_state_has_a_valid_default_region(): void
    {
        foreach (BrazilLocations::stateCodes() as $uf) {
            $defaultSlug = BrazilRegions::resolveDefaultRegionForState($uf);
            $this->assertNotNull($defaultSlug, "Missing default region for state {$uf}.");
            $this->assertTrue(BrazilRegions::isValid($defaultSlug), "Invalid default region '{$defaultSlug}' for state {$uf}.");
        }
    }

    public function test_accent_insensitive_search_extra_wedding_cities_and_interstate_hubs(): void
    {
        // Accent-insensitive and case-insensitive resolution
        $this->assertSame('sao-paulo-e-grande-sp', BrazilRegions::resolveRegionForCity('sao paulo', 'sp'));
        $this->assertSame('sao-paulo-e-grande-sp', BrazilRegions::resolveRegionForCity('SÃO PAULO'));
        $this->assertSame('florianopolis-e-litoral-sul-sc', BrazilRegions::resolveRegionForCity('florianopolis'));
        $this->assertSame('brasilia-e-entorno', BrazilRegions::resolveRegionForCity('brasilia', 'DF'));

        // Extra popular wedding destinations requested in Spec 14
        $this->assertSame('campinas-e-regiao', BrazilRegions::resolveRegionForCity('Valinhos'));
        $this->assertSame('campinas-e-regiao', BrazilRegions::resolveRegionForCity('Holambra'));
        $this->assertSame('campinas-e-regiao', BrazilRegions::resolveRegionForCity('Itatiba'));
        $this->assertSame('vale-do-paraiba-e-mantiqueira', BrazilRegions::resolveRegionForCity('Monte Verde'));
        $this->assertSame('litoral-norte-sp', BrazilRegions::resolveRegionForCity('Maresias'));
        $this->assertSame('sul-da-bahia-trancoso-porto-seguro', BrazilRegions::resolveRegionForCity('Caraíva'));
        $this->assertSame('sul-da-bahia-trancoso-porto-seguro', BrazilRegions::resolveRegionForCity("Arraial d'Ajuda"));

        // Interstate hubs crossing state borders
        $mantiqueira = BrazilRegions::find('vale-do-paraiba-e-mantiqueira');
        $this->assertNotNull($mantiqueira);
        $this->assertSame(['SP', 'MG'], $mantiqueira['states']);

        $saoFrancisco = BrazilRegions::find('vale-do-sao-francisco');
        $this->assertNotNull($saoFrancisco);
        $this->assertSame(['PE', 'BA'], $saoFrancisco['states']);

        $brasilia = BrazilRegions::find('brasilia-e-entorno');
        $this->assertNotNull($brasilia);
        $this->assertSame(['DF', 'GO'], $brasilia['states']);
    }

    public function test_static_js_brazil_regions_is_in_sync_with_php_catalog(): void
    {
        $jsPath = resource_path('js/brazil-regions.js');
        $this->assertFileExists($jsPath);

        $contents = file_get_contents($jsPath);
        $this->assertIsString($contents);

        $start = strpos($contents, '[');
        $end = strpos($contents, '];');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);

        $json = substr($contents, $start, $end - $start + 1);
        $decoded = json_decode($json, true);

        $this->assertIsArray($decoded);
        $this->assertSame(array_values(BrazilRegions::all()), $decoded);
    }
}
