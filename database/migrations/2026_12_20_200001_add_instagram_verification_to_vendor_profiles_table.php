<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('vendor_profiles', function (Blueprint $table) {
            $table->timestamp('instagram_verified_at')->nullable()->index()->after('instagram_last_synced_at');
            $table->string('instagram_verified_username', 100)->nullable()->after('instagram_verified_at');
        });

        // Deduplicate legacy instagram_user_id values before adding the partial unique index.
        $duplicateInstagramIds = DB::table('vendor_profiles')
            ->select('instagram_user_id')
            ->whereNotNull('instagram_user_id')
            ->whereRaw("BTRIM(instagram_user_id) <> ''")
            ->groupBy('instagram_user_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('instagram_user_id');

        foreach ($duplicateInstagramIds as $duplicateInstagramId) {
            $orderedIds = DB::table('vendor_profiles')
                ->where('instagram_user_id', $duplicateInstagramId)
                ->orderByDesc('has_paid_portfolio')
                ->orderByRaw('portfolio_expires_at DESC NULLS LAST')
                ->orderBy('id')
                ->pluck('id');

            $idsToClear = $orderedIds->slice(1)->values()->all();

            if ($idsToClear !== []) {
                DB::table('vendor_profiles')
                    ->whereIn('id', $idsToClear)
                    ->update([
                        'instagram_user_id' => null,
                        'instagram_access_token' => null,
                        'instagram_token_expires_at' => null,
                    ]);
            }
        }

        // Backfill verification metadata for remaining legacy connected profiles.
        $connectedProfiles = DB::table('vendor_profiles')
            ->select(['id', 'instagram', 'instagram_last_synced_at'])
            ->whereNotNull('instagram_user_id')
            ->whereRaw("BTRIM(instagram_user_id) <> ''")
            ->orderBy('id')
            ->get();

        $now = now();

        foreach ($connectedProfiles as $profile) {
            $rawHandle = is_string($profile->instagram) ? trim($profile->instagram) : '';
            $normalizedHandle = $rawHandle !== ''
                ? Str::limit('@'.ltrim($rawHandle, '@'), 100, '')
                : null;

            DB::table('vendor_profiles')
                ->where('id', $profile->id)
                ->update([
                    'instagram_verified_at' => $profile->instagram_last_synced_at ?? $now,
                    'instagram_verified_username' => $normalizedHandle,
                ]);
        }

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX vendor_profiles_instagram_user_id_unique
            ON vendor_profiles (instagram_user_id)
            WHERE instagram_user_id IS NOT NULL AND instagram_user_id <> ''
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS vendor_profiles_instagram_user_id_unique');

        Schema::table('vendor_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'instagram_verified_at',
                'instagram_verified_username',
            ]);
        });
    }
};
