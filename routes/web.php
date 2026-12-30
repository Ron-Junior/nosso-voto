<?php

use App\Http\Controllers\Extension\ExtensionInspirationController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\Vendor\InstagramOAuthController;
use App\Http\Controllers\Vendor\VendorContactRedirectController;
use App\Http\Middleware\AddNoIndexHeader;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsCouple;
use App\Http\Middleware\EnsureUserIsVendor;
use App\Livewire\Account\DeleteAccountData;
use App\Livewire\Admin\PlatformSettings;
use App\Livewire\Admin\VendorFeeExemptions;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Dashboard\UserPanel;
use App\Livewire\Gifts\CoupleGiftsWallet;
use App\Livewire\Gifts\PublicWeddingGifts;
use App\Livewire\Vendor\VendorSchedule;
use App\Livewire\Vendor\VendorShowcase;
use App\Livewire\Wedding\CoupleCalendar;
use App\Livewire\Wedding\CoupleChecklist;
use App\Livewire\Wedding\CoupleDashboard;
use App\Livewire\Wedding\PinterestBoard;
use App\Livewire\Wedding\PublicCoupleProfile;
use App\Livewire\Wedding\PwaShareTarget;
use App\Livewire\Wedding\VendorWeddingAccess;
use App\Models\VendorContactClick;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::get('/app', function () {
    return Auth::check()
        ? redirect(Auth::user()->homeRoute())
        : redirect()->route('login');
})->name('pwa.entry');

Route::get('/privacidade', [LegalPageController::class, 'privacy'])->name('legal.privacy');
Route::get('/termos', [LegalPageController::class, 'terms'])->name('legal.terms');
Route::get('/exclusao-de-dados', [LegalPageController::class, 'dataDeletion'])->name('legal.data-deletion');

Route::get('/vitrine', VendorShowcase::class)->name('showcase.index');
Route::get('/vitrine/{slug}/conversar/{channel}', VendorContactRedirectController::class)
    ->whereIn('channel', VendorContactClick::CHANNELS)
    ->middleware('throttle:60,1')
    ->name('showcase.contact');
Route::get('/vitrine/{slug}', VendorShowcase::class)->name('showcase.show');
Route::get('/noivos/{slug}', PublicCoupleProfile::class)
    ->middleware(AddNoIndexHeader::class)
    ->name('couple.public-profile');
Route::get('/casamento/{slug}', PublicWeddingGifts::class)->name('gifts.public');

Route::get('/acesso/profissional/{token}', VendorWeddingAccess::class)
    ->name('vendor.wedding.access');

Route::prefix('api/extension')->name('extension.')->group(function () {
    Route::get('/session', [ExtensionInspirationController::class, 'session'])
        ->name('session');
    Route::post('/inspirations', [ExtensionInspirationController::class, 'store'])
        ->name('inspirations.store');
    Route::patch('/inspirations/{inspiration}', [ExtensionInspirationController::class, 'update'])
        ->whereNumber('inspiration')
        ->name('inspirations.update');
    Route::delete('/inspirations/{inspiration}', [ExtensionInspirationController::class, 'destroy'])
        ->whereNumber('inspiration')
        ->name('inspirations.destroy');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/cadastro', Register::class)->name('register');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', function (Request $request) {
        $isPwaStandalone = $request->boolean('pwa_standalone');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $isPwaStandalone
            ? redirect()->route('login')
            : redirect()->route('home');
    })->name('logout');

    Route::get('/conta/excluir-dados', DeleteAccountData::class)->name('account.data-deletion');

    Route::middleware(EnsureUserIsCouple::class)->group(function () {
        Route::get('/painel', CoupleDashboard::class)->name('dashboard');
        Route::get('/calendario', CoupleCalendar::class)->name('calendar.index');
        Route::get('/checklist', CoupleChecklist::class)->name('checklist.index');
        Route::get('/presentes', CoupleGiftsWallet::class)->name('gifts.index');
        Route::get('/inspiracoes', PinterestBoard::class)->name('inspirations.index');
        Route::get('/compartilhar-pin', PwaShareTarget::class)->name('inspirations.pwa-share');
    });

    Route::middleware(EnsureUserIsVendor::class)->group(function () {
        Route::get('/fornecedor/painel', UserPanel::class)->name('vendor.dashboard');
        Route::get('/fornecedor/agenda', VendorSchedule::class)->name('vendor.schedule');
        Route::get('/fornecedor/instagram/conectar', [InstagramOAuthController::class, 'redirect'])
            ->name('vendor.instagram.connect');
        Route::get('/fornecedor/instagram/callback', [InstagramOAuthController::class, 'callback'])
            ->name('vendor.instagram.callback');
    });

    Route::get('/admin/configuracoes', PlatformSettings::class)
        ->middleware(EnsureUserIsAdmin::class)
        ->name('admin.settings');

    Route::get('/admin/fornecedores', VendorFeeExemptions::class)
        ->middleware(EnsureUserIsAdmin::class)
        ->name('admin.vendors.exemptions');
});
