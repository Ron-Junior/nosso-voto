<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Services\InstagramSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class InstagramOAuthController extends Controller
{
    public function redirect(Request $request, InstagramSyncService $instagramSyncService): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user !== null && ($user->isVendor() || $user->isAdmin()), 403);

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
            return redirect()
                ->route('vendor.dashboard', ['aba' => 'portfolio'])
                ->with('status', $exception->getMessage() ?: 'Não foi possível iniciar a conexão com o Instagram.');
        }

        return redirect()->away($authorizationUrl);
    }

    public function callback(Request $request, InstagramSyncService $instagramSyncService): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user !== null && ($user->isVendor() || $user->isAdmin()), 403);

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
        } catch (Throwable $exception) {
            return redirect()
                ->route('vendor.dashboard', ['aba' => 'portfolio'])
                ->with('status', $exception->getMessage() ?: 'Falha ao autenticar com o Instagram.');
        }

        try {
            $result = $instagramSyncService->syncProfile($connectedProfile);
            $message = "Instagram conectado com sucesso! {$result['synced']} mídias sincronizadas no seu portfólio.";
        } catch (Throwable) {
            $message = 'Instagram conectado com sucesso! Clique em "Sincronizar Feed Agora" para importar suas fotos.';
        }

        return redirect()
            ->route('vendor.dashboard', ['aba' => 'portfolio'])
            ->with('status', $message);
    }
}
