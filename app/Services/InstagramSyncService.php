<?php

namespace App\Services;

use App\Exceptions\InstagramAccountAlreadyVerifiedException;
use App\Models\VendorPortfolioItem;
use App\Models\VendorProfile;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class InstagramSyncService
{
    public const DRIVER_SIMULATED = 'simulated';

    public const DRIVER_META = 'meta';

    public function driver(): string
    {
        $configured = Str::lower(trim((string) config('services.instagram.driver', 'auto')));

        if ($configured === self::DRIVER_SIMULATED) {
            return self::DRIVER_SIMULATED;
        }

        if ($configured === self::DRIVER_META) {
            return self::DRIVER_META;
        }

        return filled(config('services.instagram.client_id'))
            && filled(config('services.instagram.client_secret'))
            ? self::DRIVER_META
            : self::DRIVER_SIMULATED;
    }

    public function isSimulated(): bool
    {
        return $this->driver() === self::DRIVER_SIMULATED;
    }

    public function getAuthorizationUrl(string $state, ?string $redirectUri = null): string
    {
        $resolvedRedirectUri = $this->resolveRedirectUri($redirectUri);

        if ($this->isSimulated()) {
            $separator = str_contains($resolvedRedirectUri, '?') ? '&' : '?';

            return $resolvedRedirectUri.$separator.http_build_query([
                'code' => 'simulated_oauth_code',
                'state' => $state,
            ]);
        }

        $clientId = trim((string) config('services.instagram.client_id'));

        if ($clientId === '') {
            throw new RuntimeException('Credenciais do Instagram/Meta (INSTAGRAM_CLIENT_ID) não estão configuradas.');
        }

        $oauthBaseUrl = rtrim((string) config('services.instagram.oauth_base_url', 'https://www.instagram.com'), '/');
        $scopes = trim((string) config('services.instagram.scopes', 'instagram_business_basic'));

        return $oauthBaseUrl.'/oauth/authorize?'.http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $resolvedRedirectUri,
            'scope' => $scopes !== '' ? $scopes : 'instagram_business_basic',
            'response_type' => 'code',
            'state' => $state,
        ]);
    }

    public function connectAccountFromCode(VendorProfile $profile, string $code, ?string $redirectUri = null): VendorProfile
    {
        if ($this->isSimulated()) {
            $instagramUserId = "ig_sim_{$profile->id}";
            $this->assertUniqueInstagramAccount($profile, $instagramUserId);

            $rawHandle = filled($profile->instagram)
                ? trim((string) $profile->instagram)
                : Str::slug($profile->business_name, '_');
            $officialUsername = Str::limit('@'.ltrim($rawHandle, '@'), 100, '');

            $this->persistVerifiedInstagram($profile, [
                'instagram_user_id' => $instagramUserId,
                'instagram_access_token' => "ig_sim_token_{$profile->id}_".Str::random(24),
                'instagram_token_expires_at' => now()->addDays(60),
                'instagram_verified_at' => now(),
                'instagram_verified_username' => $officialUsername,
                'instagram' => filled($profile->instagram) ? $profile->instagram : $officialUsername,
            ]);

            return $profile->fresh();
        }

        $clientId = trim((string) config('services.instagram.client_id'));
        $clientSecret = trim((string) config('services.instagram.client_secret'));

        if ($clientId === '' || $clientSecret === '') {
            throw new RuntimeException('Credenciais do Instagram/Meta (CLIENT_ID e CLIENT_SECRET) não estão configuradas.');
        }

        $resolvedRedirectUri = $this->resolveRedirectUri($redirectUri);
        $timeout = $this->timeout();
        $apiBaseUrl = rtrim((string) config('services.instagram.api_base_url', 'https://api.instagram.com'), '/');
        $graphBaseUrl = rtrim((string) config('services.instagram.graph_base_url', 'https://graph.instagram.com'), '/');

        $tokenResponse = Http::asForm()
            ->connectTimeout(min(3, $timeout))
            ->timeout($timeout)
            ->post("{$apiBaseUrl}/oauth/access_token", [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $resolvedRedirectUri,
                'code' => $code,
            ]);

        if (! $tokenResponse->successful()) {
            throw new RuntimeException('Não foi possível autenticar o código OAuth no Instagram.');
        }

        $shortLivedToken = trim((string) $tokenResponse->json('access_token'));

        if ($shortLivedToken === '') {
            throw new RuntimeException('O Instagram não retornou um token de acesso válido.');
        }

        $instagramUserId = trim((string) ($tokenResponse->json('user_id') ?? ''));
        $accessToken = $shortLivedToken;
        $expiresIn = (int) ($tokenResponse->json('expires_in') ?? 3600);

        $longLivedResponse = Http::connectTimeout(min(3, $timeout))
            ->timeout($timeout)
            ->acceptJson()
            ->get("{$graphBaseUrl}/access_token", [
                'grant_type' => 'ig_exchange_token',
                'client_secret' => $clientSecret,
                'access_token' => $shortLivedToken,
            ]);

        if ($longLivedResponse->successful() && filled($longLivedResponse->json('access_token'))) {
            $accessToken = trim((string) $longLivedResponse->json('access_token'));
            $expiresIn = (int) ($longLivedResponse->json('expires_in') ?? 5184000);
        }

        $username = null;

        try {
            $meResponse = Http::connectTimeout(min(3, $timeout))
                ->timeout($timeout)
                ->acceptJson()
                ->get($this->graphEndpoint('me'), [
                    'fields' => 'id,username',
                    'access_token' => $accessToken,
                ]);

            if ($meResponse->successful()) {
                if ($instagramUserId === '' && filled($meResponse->json('id'))) {
                    $instagramUserId = trim((string) $meResponse->json('id'));
                }

                if (filled($meResponse->json('username'))) {
                    $username = '@'.ltrim(trim((string) $meResponse->json('username')), '@');
                }
            }
        } catch (Throwable) {
            // Keep token response user_id when /me lookup is unavailable
        }

        if ($instagramUserId === '') {
            throw new RuntimeException('Não foi possível identificar o usuário do Instagram conectado.');
        }

        $this->assertUniqueInstagramAccount($profile, $instagramUserId);

        $verifiedUsername = $username !== null ? Str::limit($username, 100, '') : null;

        $this->persistVerifiedInstagram($profile, [
            'instagram_user_id' => $instagramUserId,
            'instagram_access_token' => $accessToken,
            'instagram_token_expires_at' => $expiresIn > 0 ? now()->addSeconds($expiresIn) : now()->addDays(60),
            'instagram_verified_at' => now(),
            'instagram_verified_username' => $verifiedUsername,
            'instagram' => filled($profile->instagram) ? $profile->instagram : ($verifiedUsername ?? $profile->instagram),
        ]);

        return $profile->fresh();
    }

    /**
     * Fetch recent media entries from the connected Instagram account (or simulated adapter).
     *
     * @return list<array{
     *     instagram_media_id: string,
     *     media_type: string,
     *     media_url: string,
     *     thumbnail_url: ?string,
     *     permalink: ?string,
     *     caption: ?string,
     *     published_at: ?CarbonInterface,
     * }>
     */
    public function fetchRecentMedia(VendorProfile $profile, ?int $limit = null): array
    {
        $resolvedLimit = max(1, $limit ?? (int) config('services.instagram.media_limit', 25));

        if ($this->isSimulated()) {
            return array_slice($this->simulatedMediaForProfile($profile), 0, $resolvedLimit);
        }

        $accessToken = trim((string) $profile->instagram_access_token);

        if ($accessToken === '') {
            throw new RuntimeException('Token de acesso do Instagram não encontrado.');
        }

        $timeout = $this->timeout();
        $response = Http::connectTimeout(min(3, $timeout))
            ->timeout($timeout)
            ->acceptJson()
            ->get($this->graphEndpoint('me/media'), [
                'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp',
                'limit' => $resolvedLimit,
                'access_token' => $accessToken,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Erro ao consultar mídias na API do Instagram.');
        }

        $rawItems = $response->json('data');

        if (! is_array($rawItems)) {
            return [];
        }

        $normalized = [];

        foreach ($rawItems as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $mediaId = trim((string) ($raw['id'] ?? ''));
            $mediaUrl = trim((string) ($raw['media_url'] ?? ''));

            if ($mediaId === '' || $mediaUrl === '') {
                continue;
            }

            $rawType = Str::upper(trim((string) ($raw['media_type'] ?? VendorPortfolioItem::MEDIA_TYPE_IMAGE)));
            $mediaType = in_array($rawType, VendorPortfolioItem::MEDIA_TYPES, true)
                ? $rawType
                : VendorPortfolioItem::MEDIA_TYPE_IMAGE;

            $thumbnailUrl = filled($raw['thumbnail_url'] ?? null) ? trim((string) $raw['thumbnail_url']) : null;
            $permalink = filled($raw['permalink'] ?? null) ? trim((string) $raw['permalink']) : null;
            $caption = filled($raw['caption'] ?? null) ? trim((string) $raw['caption']) : null;

            $publishedAt = null;
            if (filled($raw['timestamp'] ?? null)) {
                try {
                    $publishedAt = Carbon::parse((string) $raw['timestamp']);
                } catch (Throwable) {
                    $publishedAt = null;
                }
            }

            $normalized[] = [
                'instagram_media_id' => $mediaId,
                'media_type' => $mediaType,
                'media_url' => $mediaUrl,
                'thumbnail_url' => $thumbnailUrl,
                'permalink' => $permalink,
                'caption' => $caption,
                'published_at' => $publishedAt,
            ];
        }

        return $normalized;
    }

    /**
     * Synchronize Instagram media into vendor_portfolio_items idempotently via instagram_media_id.
     *
     * @return array{synced: int, created: int, updated: int, synced_at: CarbonInterface}
     */
    public function syncProfile(VendorProfile $profile, ?int $limit = null): array
    {
        if (! $profile->hasActivePaidSubscription()) {
            throw new RuntimeException('Ative ou renove a assinatura do Perfil Verificado para atualizar suas fotos do Instagram.');
        }

        if (! $profile->hasConnectedInstagram()) {
            if ($profile->hasVerifiedInstagram()) {
                throw new RuntimeException('A conexão com o Instagram expirou. Reconecte sua conta para atualizar suas fotos (seu selo Verificado permanece ativo).');
            }

            throw new RuntimeException('Conecte sua conta do Instagram antes de atualizar suas fotos.');
        }

        $mediaItems = $this->fetchRecentMedia($profile, $limit);

        return DB::transaction(function () use ($profile, $mediaItems): array {
            $nextOrder = (int) $profile->portfolioItems()->max('display_order');
            $created = 0;
            $updated = 0;

            foreach ($mediaItems as $media) {
                $item = VendorPortfolioItem::query()->updateOrCreate(
                    [
                        'vendor_profile_id' => $profile->id,
                        'instagram_media_id' => $media['instagram_media_id'],
                    ],
                    [
                        'source' => VendorPortfolioItem::SOURCE_INSTAGRAM,
                        'media_type' => $media['media_type'],
                        'media_url' => $media['media_url'],
                        'thumbnail_url' => $media['thumbnail_url'],
                        'permalink' => $media['permalink'],
                        'caption' => $media['caption'],
                        'published_at' => $media['published_at'],
                    ],
                );

                if ($item->wasRecentlyCreated) {
                    $nextOrder++;
                    $item->forceFill([
                        'display_order' => $nextOrder,
                        'is_visible' => true,
                    ])->save();
                    $created++;
                } else {
                    $updated++;
                }
            }

            $syncedAt = now();
            $profile->forceFill(['instagram_last_synced_at' => $syncedAt])->save();

            return [
                'synced' => count($mediaItems),
                'created' => $created,
                'updated' => $updated,
                'synced_at' => $syncedAt,
            ];
        });
    }

    public function refreshLongLivedToken(VendorProfile $profile): VendorProfile
    {
        $accessToken = trim((string) $profile->instagram_access_token);

        if ($accessToken === '') {
            throw new RuntimeException('Token de acesso do Instagram não encontrado para renovação.');
        }

        if ($this->isSimulated()) {
            $profile->forceFill([
                'instagram_token_expires_at' => now()->addDays(60),
            ])->save();

            return $profile->fresh();
        }

        $timeout = $this->timeout();
        $graphBaseUrl = rtrim((string) config('services.instagram.graph_base_url', 'https://graph.instagram.com'), '/');

        $response = Http::connectTimeout(min(3, $timeout))
            ->timeout($timeout)
            ->acceptJson()
            ->get("{$graphBaseUrl}/refresh_access_token", [
                'grant_type' => 'ig_refresh_token',
                'access_token' => $accessToken,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Não foi possível renovar o token long-lived do Instagram.');
        }

        $refreshedToken = trim((string) ($response->json('access_token') ?? ''));

        if ($refreshedToken === '') {
            throw new RuntimeException('A API do Instagram não retornou um novo token válido na renovação.');
        }

        $expiresIn = (int) ($response->json('expires_in') ?? 0);

        $profile->forceFill([
            'instagram_access_token' => $refreshedToken,
            'instagram_token_expires_at' => $expiresIn > 0 ? now()->addSeconds($expiresIn) : now()->addDays(60),
        ])->save();

        return $profile->fresh();
    }

    public function disconnectProfile(VendorProfile $profile): VendorProfile
    {
        $profile->forceFill([
            'instagram_user_id' => null,
            'instagram_access_token' => null,
            'instagram_token_expires_at' => null,
            'instagram_verified_at' => null,
            'instagram_verified_username' => null,
        ])->save();

        return $profile->fresh();
    }

    private function assertUniqueInstagramAccount(VendorProfile $profile, string $instagramUserId): void
    {
        $alreadyLinked = VendorProfile::query()
            ->where('instagram_user_id', $instagramUserId)
            ->whereKeyNot($profile->id)
            ->exists();

        if ($alreadyLinked) {
            throw new InstagramAccountAlreadyVerifiedException('Esta conta do Instagram já está verificada em outro perfil profissional.');
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function persistVerifiedInstagram(VendorProfile $profile, array $attributes): void
    {
        try {
            $profile->forceFill($attributes)->save();
        } catch (UniqueConstraintViolationException) {
            throw new InstagramAccountAlreadyVerifiedException('Esta conta do Instagram já está verificada em outro perfil profissional.');
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23505') {
                throw new InstagramAccountAlreadyVerifiedException('Esta conta do Instagram já está verificada em outro perfil profissional.');
            }

            throw $exception;
        }
    }

    private function resolveRedirectUri(?string $redirectUri): string
    {
        $resolved = filled($redirectUri)
            ? trim((string) $redirectUri)
            : trim((string) config('services.instagram.redirect_uri'));

        return $resolved !== '' ? $resolved : route('vendor.instagram.callback');
    }

    private function graphEndpoint(string $path): string
    {
        $graphBaseUrl = rtrim((string) config('services.instagram.graph_base_url', 'https://graph.instagram.com'), '/');
        $graphVersion = trim((string) config('services.instagram.graph_version', 'v21.0'), '/');
        $cleanPath = ltrim($path, '/');

        return $graphVersion !== ''
            ? "{$graphBaseUrl}/{$graphVersion}/{$cleanPath}"
            : "{$graphBaseUrl}/{$cleanPath}";
    }

    private function timeout(): int
    {
        return max(2, (int) config('services.instagram.timeout', 10));
    }

    /**
     * Build deterministic wedding-themed Instagram items for local development and testing.
     *
     * @return list<array{
     *     instagram_media_id: string,
     *     media_type: string,
     *     media_url: string,
     *     thumbnail_url: ?string,
     *     permalink: ?string,
     *     caption: ?string,
     *     published_at: CarbonInterface,
     * }>
     */
    private function simulatedMediaForProfile(VendorProfile $profile): array
    {
        $businessName = trim((string) $profile->business_name);
        $region = trim("{$profile->city} - {$profile->state}");

        return [
            [
                'instagram_media_id' => "ig_sim_{$profile->id}_1",
                'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                'media_url' => 'https://images.unsplash.com/photo-1519741497674-611481863552?auto=format&fit=crop&w=900&q=80',
                'thumbnail_url' => null,
                'permalink' => "https://www.instagram.com/p/NV{$profile->id}001/",
                'caption' => "Cerimônia ao pôr do sol assinada por {$businessName} em tons terracota e areia.",
                'published_at' => now()->subDays(2),
            ],
            [
                'instagram_media_id' => "ig_sim_{$profile->id}_2",
                'media_type' => VendorPortfolioItem::MEDIA_TYPE_CAROUSEL_ALBUM,
                'media_url' => 'https://images.unsplash.com/photo-1519225421980-715cb0215aed?auto=format&fit=crop&w=900&q=80',
                'thumbnail_url' => null,
                'permalink' => "https://www.instagram.com/p/NV{$profile->id}002/",
                'caption' => "Detalhes da recepção e mesa dos convidados produzidos por {$businessName}.",
                'published_at' => now()->subDays(6),
            ],
            [
                'instagram_media_id' => "ig_sim_{$profile->id}_3",
                'media_type' => VendorPortfolioItem::MEDIA_TYPE_VIDEO,
                'media_url' => "https://www.instagram.com/reel/NV{$profile->id}003/",
                'thumbnail_url' => 'https://images.unsplash.com/photo-1511285560929-80b456fea0bc?auto=format&fit=crop&w=900&q=80',
                'permalink' => "https://www.instagram.com/reel/NV{$profile->id}003/",
                'caption' => "Bastidores e emoção do grande dia com {$businessName}.",
                'published_at' => now()->subDays(11),
            ],
            [
                'instagram_media_id' => "ig_sim_{$profile->id}_4",
                'media_type' => VendorPortfolioItem::MEDIA_TYPE_IMAGE,
                'media_url' => 'https://images.unsplash.com/photo-1522673607200-164d1b6ce486?auto=format&fit=crop&w=900&q=80',
                'thumbnail_url' => null,
                'permalink' => "https://www.instagram.com/p/NV{$profile->id}004/",
                'caption' => "Casamentos autorais em {$region} • {$businessName}.",
                'published_at' => now()->subDays(18),
            ],
        ];
    }
}
