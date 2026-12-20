<?php

namespace Tests\Unit;

use App\Services\InviteTokenAccessResolver;
use App\Services\WeddingChecklistService;
use App\Support\BrazilLocations;
use App\Support\RequestTiming;
use Collator;
use Tests\TestCase;

class PerformanceSupportTest extends TestCase
{
    public function test_brazil_locations_all_cities_by_state_is_pre_sorted_for_pt_br(): void
    {
        $collator = class_exists(Collator::class) ? Collator::create('pt_BR') : null;
        $citiesByState = BrazilLocations::allCitiesByState();

        $this->assertCount(27, $citiesByState);

        foreach ($citiesByState as $uf => $cities) {
            $expected = $cities;

            if ($collator !== null) {
                $collator->sort($expected);
            } else {
                sort($expected, SORT_LOCALE_STRING | SORT_FLAG_CASE);
            }

            $this->assertSame(array_values($expected), $cities, "State {$uf} cities must stay sorted in pt_BR order.");
        }
    }

    public function test_request_timing_is_scoped_and_resets_when_scoped_instances_are_forgotten(): void
    {
        $first = app(RequestTiming::class);
        $first->markStarted(1234.56);
        $first->recordQuery(12.5);

        $this->assertSame(1234.56, app(RequestTiming::class)->startedAt());
        $this->assertSame(1, app(RequestTiming::class)->queryCount());
        $this->assertSame(12.5, app(RequestTiming::class)->queryTimeMs());

        $first->resetQueries();

        $this->assertSame(1234.56, $first->startedAt());
        $this->assertSame(0, $first->queryCount());
        $this->assertSame(0.0, $first->queryTimeMs());

        $first->recordQuery(4.2);
        $first->reset();

        $this->assertNull($first->startedAt());
        $this->assertSame(0, $first->queryCount());
        $this->assertSame(0.0, $first->queryTimeMs());

        $first->markStarted(2000.0);
        $first->recordQuery(3.0);

        $this->app->forgetScopedInstances();

        $next = app(RequestTiming::class);

        $this->assertNotSame($first, $next);
        $this->assertNull($next->startedAt());
        $this->assertSame(0, $next->queryCount());
        $this->assertSame(0.0, $next->queryTimeMs());
    }

    public function test_invite_token_access_resolver_is_scoped_across_requests(): void
    {
        $first = app(InviteTokenAccessResolver::class);
        $sameRequest = app(InviteTokenAccessResolver::class);

        $this->assertSame($first, $sameRequest);

        $this->app->forgetScopedInstances();

        $nextRequest = app(InviteTokenAccessResolver::class);

        $this->assertNotSame($first, $nextRequest);
    }

    public function test_wedding_checklist_service_is_scoped_and_stateless_across_requests(): void
    {
        $first = app(WeddingChecklistService::class);
        $sameRequest = app(WeddingChecklistService::class);

        $this->assertSame($first, $sameRequest);

        $this->app->forgetScopedInstances();

        $nextRequest = app(WeddingChecklistService::class);

        $this->assertNotSame($first, $nextRequest);
    }

    public function test_static_js_brazil_locations_matches_php_brazil_locations(): void
    {
        $jsPath = resource_path('js/brazil-locations.js');
        $this->assertFileExists($jsPath);

        $contents = file_get_contents($jsPath);
        $this->assertIsString($contents);

        $jsonStart = strpos($contents, '{');
        $jsonEnd = strrpos($contents, '}');
        $this->assertNotFalse($jsonStart);
        $this->assertNotFalse($jsonEnd);

        $decoded = json_decode(substr($contents, $jsonStart, $jsonEnd - $jsonStart + 1), true);
        $this->assertSame(BrazilLocations::allCitiesByState(), $decoded);
    }

    public function test_global_toast_component_listens_for_livewire_and_client_toast_events(): void
    {
        $html = view('components.toast', ['listen' => true])->render();

        $this->assertStringContainsString('@toast.window', $html);
        $this->assertStringContainsString('@client-toast.window', $html);
        $this->assertStringContainsString('data-toast-listener', $html);
    }
}
