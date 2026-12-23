<?php

namespace App\Http\Controllers\Vendor;

use App\Exceptions\InstagramAccountAlreadyVerifiedException;
use App\Exceptions\InstagramAccountNotFoundException;
use App\Http\Controllers\Controller;
use App\Jobs\SyncVendorInstagramPortfolioJob;
use App\Services\InstagramSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class InstagramOAuthController extends Controller
{
    public function redirect(Request $request, InstagramSyncService $instagramSyncService): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user !== null && $user->isVendor(), 403);

        $profile = $user->vendorProfile()->first();

        if ($profile === null) {
            return redirect()
                ->route('vendor.dashboard', ['aba' => 'portfolio'])
                ->with('status', 'Configure seu perfil profissional antes de conectar o Instagram.');
        }

        if (! $profile->hasActivePaidSubscription()) {
            return redirect()
                ->route('vendor.dashboard', ['aba' => 'portfolio'])
                ->with('status', 'Assine o Perfil Verificado para conectar sua conta do Instagram.');
        }

        $state = Str::random(40);
        $request->session()->put('instagram_oauth_state', $state);

        try {
            $authorizationUrl = $instagramSyncService->getAuthorizationUrl(
                $state,
                route('vendor.instagram.callback'),
            );
        } catch (Throwable $exception) {
            Log::warning('Instagram authorization redirect failed', [
                'vendor_profile_id' => $profile->id,
                'error' => $exception->getMessage(),
            ]);

            return redirect()
                ->route('vendor.dashboard', ['aba' => 'portfolio'])
                ->with('status', 'Não foi possível iniciar a conexão com o Instagram agora. Tente novamente em instantes.');
        }

        return redirect()->away($authorizationUrl);
    }

    public function callback(Request $request, InstagramSyncService $instagramSyncService): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user !== null && $user->isVendor(), 403);

        if ($request->filled('error')) {
            $request->session()->forget('instagram_oauth_state');

            return redirect()
                ->route('vendor.dashboard', ['aba' => 'portfolio'])
                ->with('status', 'Conexão com o Instagram cancelada ou não autorizada.');
        }

        $expectedState = (string) $request->session()->pull('instagram_oauth_state', '');
        $incomingState = (string) $request->query('state', '');
        $code = trim((string) $request->query('code', ''));

        if (
            $expectedState === ''
            || $incomingState === ''
            || ! hash_equals($expectedState, $incomingState)
            || $code === ''
        ) {
            return redirect()
                ->route('vendor.dashboard', ['aba' => 'portfolio'])
                ->with('status', 'Não foi possível validar o retorno do Instagram. Tente conectar novamente.');
        }

        $profile = $user->vendorProfile()->first();

        if ($profile === null || ! $profile->hasActivePaidSubscription()) {
            return redirect()
                ->route('vendor.dashboard', ['aba' => 'portfolio'])
                ->with('status', 'Assine o Perfil Verificado antes de concluir a integração com o Instagram.');
        }

        try {
            $connectedProfile = $instagramSyncService->connectAccountFromCode(
                $profile,
                $code,
                route('vendor.instagram.callback'),
            );
        } catch (InstagramAccountAlreadyVerifiedException|InstagramAccountNotFoundException $exception) {
            return redirect()
                ->route('vendor.dashboard', ['aba' => 'portfolio'])
                ->with('status', $exception->getMessage());
        } catch (Throwable $exception) {
            Log::warning('Instagram OAuth callback failed', [
                'vendor_profile_id' => $profile->id,
                'error' => $exception->getMessage(),
            ]);

            return redirect()
                ->route('vendor.dashboard', ['aba' => 'portfolio'])
                ->with('status', 'Não foi possível conectar sua conta do Instagram agora. Tente novamente em instantes.');
        }

        Cache::put(
            SyncVendorInstagramPortfolioJob::pendingCacheKey($connectedProfile->id),
            [
                'started_at' => now()->toIso8601String(),
                'previous_synced_at' => $connectedProfile->instagram_last_synced_at?->toIso8601String(),
            ],
            SyncVendorInstagramPortfolioJob::PENDING_TTL_SECONDS,
        );

        SyncVendorInstagramPortfolioJob::dispatch($connectedProfile->id);

        return redirect()
            ->route('vendor.dashboard', ['aba' => 'portfolio'])
            ->with('status', 'Instagram conectado com sucesso! Suas fotos estão sendo importadas automaticamente.');
    }
}
