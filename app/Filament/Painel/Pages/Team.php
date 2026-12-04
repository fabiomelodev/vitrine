<?php

namespace App\Filament\Painel\Pages;

use App\Enums\StoreRole;
use App\Models\Store;
use App\Models\StoreInvitation;
use App\Models\User;
use App\Support\StoreTeam;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Página "Equipe": só o(a) dono(a) vê. Convida, reenvia e remove pessoas.
 */
class Team extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Equipe';

    protected static ?string $title = 'Equipe';

    protected static ?string $slug = 'equipe';

    protected static string|UnitEnum|null $navigationGroup = 'Gestão';

    protected static ?int $navigationSort = 80;

    protected string $view = 'filament.painel.pages.team';

    public string $email = '';

    public static function canAccess(): bool
    {
        return StoreTeam::currentIsOwner();
    }

    public function invite(): void
    {
        $this->validate(
            ['email' => ['required', 'email', 'max:150']],
            ['email.required' => 'Informe o e-mail.', 'email.email' => 'E-mail inválido.'],
        );

        $result = StoreTeam::invite($this->store(), $this->email, auth()->user());

        Notification::make()
            ->title($result === StoreTeam::ADDED ? 'Pessoa adicionada à equipe' : 'Convite enviado')
            ->body($result === StoreTeam::ADDED
                ? "{$this->email} já tinha conta e já pode acessar a loja. Avisamos por e-mail."
                : "Enviamos um link para {$this->email} criar a senha. Ele vale por ".StoreTeam::INVITE_DAYS.' dias.')
            ->success()
            ->send();

        $this->email = '';
    }

    public function resend(int $invitationId): void
    {
        $invitation = $this->invitation($invitationId);

        StoreTeam::invite($this->store(), $invitation->email, auth()->user());

        Notification::make()->title('Convite reenviado')->body("Um novo link foi enviado para {$invitation->email}. O anterior deixou de valer.")->success()->send();
    }

    public function cancelInvite(int $invitationId): void
    {
        $this->invitation($invitationId)->delete();

        Notification::make()->title('Convite cancelado')->success()->send();
    }

    public function removeMember(int $userId): void
    {
        $user = $this->store()->users()->whereKey($userId)->firstOrFail();

        StoreTeam::remove($this->store(), $user);

        Notification::make()->title('Removido(a) da equipe')->body("{$user->name} não acessa mais esta loja.")->success()->send();
    }

    protected function store(): Store
    {
        return Filament::getTenant();
    }

    protected function invitation(int $id): StoreInvitation
    {
        return StoreInvitation::query()->where('store_id', $this->store()->getKey())->whereNull('accepted_at')->findOrFail($id);
    }

    protected function getViewData(): array
    {
        $store = $this->store();

        return [
            'members' => $store->users()->orderByPivot('created_at')->get()
                ->sortBy(fn (User $u) => $u->pivot->role === StoreRole::Owner->value ? 0 : 1)
                ->values(),
            'invitations' => StoreInvitation::query()->where('store_id', $store->getKey())->whereNull('accepted_at')->latest()->get(),
            'max' => StoreTeam::MAX_STAFF,
            'staffCount' => StoreTeam::staffCount($store),
            'slotsLeft' => StoreTeam::slotsLeft($store),
            'me' => auth()->id(),
        ];
    }
}
