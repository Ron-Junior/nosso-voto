<?php

namespace App\Livewire\Account;

use App\Exceptions\AccountDeletionBlockedException;
use App\Models\User;
use App\Models\VendorProfile;
use App\Services\AccountDeletionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Excluir Meus Dados — Nosso Voto')]
class DeleteAccountData extends Component
{
    public string $password = '';

    public bool $confirmDeletion = false;

    public function mount(): void
    {
        $this->authorizeNonAdminUser();
    }

    /**
     * @return array<string, int|float|bool|string|null>
     */
    #[Computed]
    public function summary(): array
    {
        $user = $this->authorizeNonAdminUser();

        if ($user->isVendor()) {
            $profiles = $user->vendorProfiles()
                ->withCount(['portfolioItems', 'blockedDates'])
                ->get();

            $portfolioItemsCount = (int) $profiles->sum('portfolio_items_count');
            $blockedDatesCount = (int) $profiles->sum('blocked_dates_count');

            $hasInstagramConnected = $profiles->contains(
                static fn (VendorProfile $profile): bool => $profile->hasVerifiedInstagram()
                    || filled($profile->instagram_user_id)
                    || filled($profile->instagram_access_token),
            );

            $instagramHandle = $profiles
                ->map(static fn (VendorProfile $profile): ?string => $profile->officialInstagramHandle())
                ->filter()
                ->first();

            return [
                'role' => User::ROLE_VENDOR,
                'profiles_count' => $profiles->count(),
                'business_name' => $profiles->first()?->business_name,
                'portfolio_items_count' => $portfolioItemsCount,
                'blocked_dates_count' => $blockedDatesCount,
                'has_instagram_connected' => $hasInstagramConnected,
                'instagram_handle' => $instagramHandle,
                'has_instagram_data' => $hasInstagramConnected || $portfolioItemsCount > 0,
            ];
        }

        $wedding = $user->wedding()
            ->withCount([
                'vendors',
                'pinterestInspirations',
                'checklistItems',
                'events',
                'giftItems',
            ])
            ->first();

        return [
            'role' => User::ROLE_COUPLE,
            'has_wedding' => $wedding !== null,
            'couple_title' => $wedding?->coupleTitle(),
            'vendors_count' => (int) ($wedding?->vendors_count ?? 0),
            'inspirations_count' => (int) ($wedding?->pinterest_inspirations_count ?? 0),
            'checklist_items_count' => (int) ($wedding?->checklist_items_count ?? 0),
            'events_count' => (int) ($wedding?->events_count ?? 0),
            'gift_items_count' => (int) ($wedding?->gift_items_count ?? 0),
            'wallet_balance_available' => round((float) ($wedding?->wallet_balance_available ?? 0), 2),
        ];
    }

    #[Computed]
    public function blockingReason(): ?string
    {
        return app(AccountDeletionService::class)->blockingReason($this->authorizeNonAdminUser());
    }

    public function removeInstagramData(AccountDeletionService $accountDeletionService): void
    {
        $user = $this->authorizeNonAdminUser();
        abort_unless($user->isVendor(), 403);

        $accountDeletionService->removeVendorInstagramData($user);

        unset($this->summary);

        $this->dispatch('toast', message: 'Sua conexão e as fotos importadas do Instagram foram removidas com sucesso.');
    }

    public function deleteAccount(AccountDeletionService $accountDeletionService): void
    {
        $user = $this->authorizeNonAdminUser();
        $reason = $accountDeletionService->blockingReason($user);

        if ($reason !== null) {
            $this->addError('deletion', $reason);
            unset($this->blockingReason);

            return;
        }

        $this->validate([
            'confirmDeletion' => ['accepted'],
            'password' => ['required', 'string', 'current_password'],
        ], [
            'confirmDeletion.accepted' => 'Marque a confirmação de ciência para prosseguir com a exclusão da conta.',
            'password.required' => 'Informe sua senha atual para confirmar a exclusão.',
            'password.current_password' => 'A senha informada está incorreta.',
        ]);

        try {
            $accountDeletionService->deleteAccount($user);
        } catch (AccountDeletionBlockedException $exception) {
            $this->addError('deletion', $exception->getMessage());
            unset($this->blockingReason);

            return;
        }

        Auth::logoutCurrentDevice();
        session()->invalidate();
        session()->regenerateToken();
        session()->flash('status', 'Sua conta e seus dados foram excluídos com sucesso.');

        $this->redirectRoute('home');
    }

    public function render(): View
    {
        $user = $this->authorizeNonAdminUser();

        return view('livewire.account.delete-account-data', [
            'isVendor' => $user->isVendor(),
            'userEmail' => $user->email,
            'homeRoute' => $user->homeRoute(),
        ]);
    }

    private function authorizeNonAdminUser(): User
    {
        $user = Auth::user();
        abort_if($user === null || $user->isAdmin(), 403);

        return $user;
    }
}
