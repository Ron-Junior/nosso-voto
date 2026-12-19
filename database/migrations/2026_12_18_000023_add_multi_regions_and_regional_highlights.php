<?php

use App\Support\BrazilRegions;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('vendor_profiles', function (Blueprint $table) {
            $table->boolean('serves_nationwide')->default(false)->index();
        });

        Schema::create('vendor_service_regions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_profile_id')->constrained('vendor_profiles')->cascadeOnDelete();
            $table->string('region_slug', 64);
            $table->timestamps();

            $table->unique(['vendor_profile_id', 'region_slug']);
            $table->index(['region_slug', 'vendor_profile_id']);
        });

        Schema::create('vendor_regional_highlights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_profile_id')->constrained('vendor_profiles')->cascadeOnDelete();
            $table->string('region_slug', 64);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at');
            $table->decimal('price_paid', 10, 2)->nullable();
            $table->timestamps();

            $table->unique(['vendor_profile_id', 'region_slug']);
            $table->index(['region_slug', 'expires_at', 'vendor_profile_id']);
        });

        Schema::table('banner_cycles', function (Blueprint $table) {
            $table->string('region_slug', 64)->nullable();
            $table->string('city')->nullable()->change();
            $table->string('state', 2)->nullable()->change();
        });

        $now = now();

        // Backfill vendor_service_regions and active legacy highlights
        foreach (DB::table('vendor_profiles')->select(['id', 'city', 'state', 'is_regional_highlight', 'highlight_expires_at'])->orderBy('id')->cursor() as $row) {
            $regionSlug = BrazilRegions::resolveRegion($row->city, $row->state);

            if ($regionSlug !== null) {
                DB::table('vendor_service_regions')->insertOrIgnore([
                    'vendor_profile_id' => $row->id,
                    'region_slug' => $regionSlug,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $expiresAt = $row->highlight_expires_at !== null
                    ? Carbon::parse($row->highlight_expires_at)
                    : null;

                if ((bool) $row->is_regional_highlight && ($expiresAt === null || $expiresAt->isFuture())) {
                    DB::table('vendor_regional_highlights')->insertOrIgnore([
                        'vendor_profile_id' => $row->id,
                        'region_slug' => $regionSlug,
                        'starts_at' => $now,
                        'expires_at' => $expiresAt ?? $now->copy()->addMonth(),
                        'price_paid' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // Backfill banner_cycles.region_slug
        foreach (DB::table('banner_cycles')->select(['id', 'city', 'state'])->orderBy('id')->cursor() as $cycle) {
            $regionSlug = BrazilRegions::resolveRegion($cycle->city, $cycle->state) ?? 'sao-paulo-e-grande-sp';

            DB::table('banner_cycles')
                ->where('id', $cycle->id)
                ->update(['region_slug' => $regionSlug]);
        }

        Schema::table('banner_cycles', function (Blueprint $table) {
            $table->string('region_slug', 64)->nullable(false)->change();
            $table->index(['region_slug', 'is_active', 'starts_at', 'ends_at'], 'banner_cycles_region_active_window_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('banner_cycles', function (Blueprint $table) {
            $table->dropIndex('banner_cycles_region_active_window_idx');
            $table->dropColumn('region_slug');
        });

        DB::table('banner_cycles')->whereNull('city')->update(['city' => 'São Paulo']);
        DB::table('banner_cycles')->whereNull('state')->update(['state' => 'SP']);

        Schema::table('banner_cycles', function (Blueprint $table) {
            $table->string('city')->nullable(false)->change();
            $table->string('state', 2)->nullable(false)->change();
        });

        Schema::dropIfExists('vendor_regional_highlights');
        Schema::dropIfExists('vendor_service_regions');

        Schema::table('vendor_profiles', function (Blueprint $table) {
            $table->dropIndex(['serves_nationwide']);
            $table->dropColumn('serves_nationwide');
        });
    }
};
