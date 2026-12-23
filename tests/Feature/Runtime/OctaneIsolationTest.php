<?php

namespace Tests\Feature\Runtime;

use App\Features\BetaShowcaseHighlights;
use App\Http\Middleware\AddServerTimingHeader;
use App\Listeners\Octane\StartRequestTiming;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use App\Services\InviteTokenAccessResolver;
use App\Support\RequestTiming;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Pennant\Feature;
use PDO;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class OctaneIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_timing_uses_per_request_octane_start_without_laravel_start_drift(): void
    {
        $hadOctane = array_key_exists('LARAVEL_OCTANE', $_SERVER);
        $previousOctane = $_SERVER['LARAVEL_OCTANE'] ?? null;

        try {
            $_SERVER['LARAVEL_OCTANE'] = '1';

            // First simulated request under Octane
            $this->app->forgetScopedInstances();
            $requestOne = Request::create('/test-octane-1', 'GET');
            (new StartRequestTiming)->handle(new RequestReceived($this->app, $this->app, $requestOne));

            $responseOne = (new AddServerTimingHeader)->handle(
                $requestOne,
                static fn (): Response => new Response('ok-1'),
            );

            $timingOne = (string) $responseOne->headers->get('Server-Timing');
            $this->assertStringContainsString('oct:1', $timingOne);
            $this->assertStringContainsString('runtime;desc="cfg:', $timingOne);

            $this->assertSame(1, preg_match('/boot;dur=([0-9.]+)/', $timingOne, $bootMatchOne));
            $this->assertSame(1, preg_match('/app;dur=([0-9.]+)/', $timingOne, $appMatchOne));
            $this->assertLessThan(5000.0, (float) $bootMatchOne[1]);
            $this->assertLessThan(5000.0, (float) $appMatchOne[1]);

            // Second simulated request after forgetting scoped instances
            $this->app->forgetScopedInstances();
            $requestTwo = Request::create('/test-octane-2', 'GET');
            $firstStartedAt = null;
            (new StartRequestTiming)->handle(new RequestReceived($this->app, $this->app, $requestTwo));
            $firstStartedAt = app(RequestTiming::class)->startedAt();
            $this->assertNotNull($firstStartedAt);

            $responseTwo = (new AddServerTimingHeader)->handle(
                $requestTwo,
                static fn (): Response => new Response('ok-2'),
            );

            $timingTwo = (string) $responseTwo->headers->get('Server-Timing');
            $this->assertStringContainsString('oct:1', $timingTwo);
            $this->assertSame(1, preg_match('/boot;dur=([0-9.]+)/', $timingTwo, $bootMatchTwo));
            $this->assertSame(1, preg_match('/app;dur=([0-9.]+)/', $timingTwo, $appMatchTwo));
            $this->assertLessThan(5000.0, (float) $bootMatchTwo[1]);
            $this->assertLessThan(5000.0, (float) $appMatchTwo[1]);
        } finally {
            if ($hadOctane) {
                $_SERVER['LARAVEL_OCTANE'] = $previousOctane;
            } else {
                unset($_SERVER['LARAVEL_OCTANE']);
            }
        }
    }

    public function test_db_query_timing_does_not_accumulate_or_duplicate_across_requests(): void
    {
        $this->app->forgetScopedInstances();
        DB::select('select 1');
        $firstCount = app(RequestTiming::class)->queryCount();
        $this->assertSame(1, $firstCount);

        $this->app->forgetScopedInstances();
        $this->assertSame(0, app(RequestTiming::class)->queryCount());

        DB::select('select 1');
        $secondCount = app(RequestTiming::class)->queryCount();
        $this->assertSame(1, $secondCount);
    }

    public function test_invite_token_access_resolver_caches_within_request_and_resets_between_requests(): void
    {
        $wedding = Wedding::factory()->create();
        $vendor = WeddingVendor::factory()->create(['wedding_id' => $wedding->id]);

        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });

        $this->app->forgetScopedInstances();
        $resolver = app(InviteTokenAccessResolver::class);
        $first = $resolver->resolve($vendor->invite_token);
        $queriesAfterFirst = $queries;
        $this->assertGreaterThan(0, $queriesAfterFirst);

        $second = $resolver->resolve($vendor->invite_token);
        $this->assertSame($first->id, $second->id);
        $this->assertSame($queriesAfterFirst, $queries);

        $this->app->forgetScopedInstances();
        $nextResolver = app(InviteTokenAccessResolver::class);
        $nextResolver->resolve($vendor->invite_token);
        $this->assertGreaterThan($queriesAfterFirst, $queries);
    }

    public function test_authenticated_user_does_not_leak_between_requests(): void
    {
        $coupleA = User::factory()->couple()->create();
        $coupleB = User::factory()->couple()->create();
        Wedding::factory()->create(['user_id' => $coupleA->id]);
        Wedding::factory()->create(['user_id' => $coupleB->id]);

        $this->actingAs($coupleA)->get('/painel')->assertOk();
        $this->assertSame($coupleA->id, Auth::id());

        Auth::forgetGuards();
        $this->app->forgetScopedInstances();

        $this->actingAs($coupleB)->get('/painel')->assertOk();
        $this->assertSame($coupleB->id, Auth::id());

        Auth::forgetGuards();
        $this->app->forgetScopedInstances();
        $this->assertNull(Auth::user());
    }

    public function test_platform_setting_reflects_external_changes_after_clearing_memo_cache(): void
    {
        Cache::memo()->clear();

        $initial = PlatformSetting::current();
        $this->assertSame('4.99', (string) $initial->platform_gift_fee_percent);

        // Simulate an update performed by another worker/process bypassing this worker's memo cache
        DB::table('platform_settings')
            ->where('id', $initial->id)
            ->update(['platform_gift_fee_percent' => 6.50]);

        // Clearing shared + memo cache (as happens between requests when cache is invalidated)
        Cache::memo()->clear();
        $this->app->forgetScopedInstances();

        $refreshed = PlatformSetting::current();
        $this->assertSame('6.50', (string) $refreshed->platform_gift_fee_percent);
    }

    public function test_pennant_beta_flag_reflects_changes_after_flushing_cache(): void
    {
        Feature::flushCache();
        BetaShowcaseHighlights::deactivate();
        $this->assertFalse(BetaShowcaseHighlights::isEnabled());

        // Simulate toggle from another worker
        Feature::flushCache();
        BetaShowcaseHighlights::activate();

        Feature::flushCache();
        $this->app->forgetScopedInstances();
        $this->assertTrue(BetaShowcaseHighlights::isEnabled());

        BetaShowcaseHighlights::deactivate();
        Feature::flushCache();
        $this->assertFalse(BetaShowcaseHighlights::isEnabled());
    }

    public function test_octane_redis_database_and_trusted_proxies_configuration_invariants(): void
    {
        $pgsqlOptions = config('database.connections.pgsql.options', []);
        $this->assertFalse((bool) ($pgsqlOptions[PDO::ATTR_PERSISTENT] ?? false));

        $this->assertSame('1', (string) config('database.redis.cache.database'));
        $this->assertSame('2', (string) config('database.redis.session.database'));
        $this->assertNotSame(
            (string) config('database.redis.cache.database'),
            (string) config('database.redis.session.database'),
        );

        $this->assertSame('frankenphp', config('octane.server'));
        $this->assertContains(
            StartRequestTiming::class,
            config('octane.listeners')[RequestReceived::class] ?? [],
        );

        $this->assertTrue(array_key_exists('trusted_proxies', config('app')));

        try {
            TrustProxies::at('*');

            $request = Request::create('/test-proxy', 'GET', server: [
                'REMOTE_ADDR' => '10.0.0.10',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'nossovoto.com.br',
            ]);

            $middleware = new TrustProxies;
            $isSecure = false;

            $middleware->handle($request, static function (Request $req) use (&$isSecure): Response {
                $isSecure = $req->isSecure();

                return new Response('ok');
            });

            $this->assertTrue($isSecure);
        } finally {
            TrustProxies::flushState();
            Request::setTrustedProxies([], -1);
        }
    }

    public function test_queue_redis_isolation_after_commit_retry_after_and_scheduler_invariants(): void
    {
        $defaultDb = (string) config('database.redis.default.database');
        $cacheDb = (string) config('database.redis.cache.database');
        $sessionDb = (string) config('database.redis.session.database');
        $queueDb = (string) config('database.redis.queue.database');

        $this->assertSame('0', $defaultDb);
        $this->assertSame('1', $cacheDb);
        $this->assertSame('2', $sessionDb);
        $this->assertSame('3', $queueDb);
        $this->assertCount(4, array_unique([$defaultDb, $cacheDb, $sessionDb, $queueDb]));

        $this->assertSame('queue', config('queue.connections.redis.connection'));
        $this->assertTrue((bool) config('queue.connections.redis.after_commit'));
        $this->assertTrue((bool) config('queue.connections.database.after_commit'));
        $this->assertGreaterThan(90, (int) config('queue.connections.redis.retry_after'));
        $this->assertGreaterThan(90, (int) config('queue.connections.database.retry_after'));

        $events = collect(app(Schedule::class)->events());
        $descriptions = $events->map(fn ($event): string => (string) ($event->description ?? ''));
        $commands = $events->map(fn ($event): string => (string) ($event->command ?? ''));

        foreach ([
            'vendor-instagram-portfolio-sync',
            'payments-reconcile-pending',
            'banner-cycles-expire',
        ] as $expectedName) {
            $this->assertTrue(
                $descriptions->contains(fn (string $description): bool => str_contains($description, $expectedName)),
                "Expected scheduled job '{$expectedName}' to be registered.",
            );
        }

        $this->assertFalse(
            $descriptions->contains(fn (string $description): bool => str_contains($description, 'vendor-instagram-token-refresh')),
            'Legacy vendor-instagram-token-refresh job should not be scheduled.',
        );

        $this->assertTrue(
            $commands->contains(fn (string $command): bool => str_contains($command, 'queue:prune-failed --hours=168')),
            'Expected queue:prune-failed --hours=168 to be scheduled.',
        );
        $this->assertTrue(
            $commands->contains(fn (string $command): bool => str_contains($command, 'queue:prune-batches --hours=48')),
            'Expected queue:prune-batches --hours=48 to be scheduled.',
        );
    }
}
