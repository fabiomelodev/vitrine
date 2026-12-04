<?php

namespace App\Support;

use App\Enums\StoreRole;
use App\Models\Store;
use App\Models\StoreInvitation;
use App\Models\User;
use App\Notifications\TeamInvitationNotice;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Equipe da loja: o(a) dono(a) convida pessoas (papel Equipe), que acessam
 * pedidos, produtos, categorias, banners e métricas, mas não a assinatura,
 * as configurações da loja nem a própria equipe.
 */
class StoreTeam
{
    /** Pessoas na equipe, além do(a) dono(a). Convites pendentes contam. */
    public const MAX_STAFF = 4;

    public const INVITE_DAYS = 7;

    public const ADDED = 'added';

    public const OTHER_STORE_MESSAGE = 'Este e-mail já está ligado a outra loja. Cada conta participa de uma loja só: peça para a pessoa usar outro e-mail.';

    public const INVITED = 'invited';

    /**
     * Dono(a) da loja? O super admin tem acesso de dono(a) em todas.
     */
    public static function isOwner(?User $user, ?Store $store): bool
    {
        if (! $user || ! $store) {
            return false;
        }

        return $user->is_super_admin || $user->isOwnerOf($store);
    }

    public static function currentIsOwner(): bool
    {
        $store = Filament::getTenant();

        return $store instanceof Store && static::isOwner(auth()->user(), $store);
    }

    public static function staffCount(Store $store): int
    {
        return $store->users()->wherePivot('role', StoreRole::Staff->value)->count();
    }

    public static function pendingCount(Store $store): int
    {
        return StoreInvitation::query()->where('store_id', $store->getKey())->pending()->count();
    }

    public static function slotsLeft(Store $store): int
    {
        return max(0, self::MAX_STAFF - static::staffCount($store) - static::pendingCount($store));
    }

    /**
     * Convida por e-mail. Quem já tem conta entra direto na equipe;
     * quem não tem recebe um link para criar a senha.
     *
     * @return self::ADDED|self::INVITED
     */
    public static function invite(Store $store, string $email, User $inviter): string
    {
        $email = Str::lower(trim($email));

        if ($store->users()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Essa pessoa já faz parte da loja.']);
        }

        // Reenviar para o mesmo e-mail não gasta outra vaga.
        $existing = StoreInvitation::query()->where('store_id', $store->getKey())->where('email', $email)->pending()->exists();

        if (! $existing && static::slotsLeft($store) === 0) {
            throw ValidationException::withMessages(['email' => 'Limite de '.self::MAX_STAFF.' pessoas na equipe. Remova alguém ou cancele um convite para chamar outra pessoa.']);
        }

        $user = User::query()->where('email', $email)->first();

        // Uma conta, uma loja: quem já tem loja (ou está em outra equipe) precisa usar outro e-mail.
        if ($user && $user->stores()->exists()) {
            throw ValidationException::withMessages(['email' => static::OTHER_STORE_MESSAGE]);
        }

        if ($user) {
            DB::transaction(function () use ($store, $user, $email) {
                $store->users()->attach($user, ['role' => StoreRole::Staff->value]);
                static::forgetInvites($store, $email);
            });

            static::mail($email, new TeamInvitationNotice($store, $inviter, null));

            return self::ADDED;
        }

        $token = Str::random(48);

        DB::transaction(function () use ($store, $email, $inviter, $token) {
            static::forgetInvites($store, $email);

            StoreInvitation::create([
                'store_id' => $store->getKey(),
                'email' => $email,
                'token_hash' => StoreInvitation::hashToken($token),
                'invited_by' => $inviter->getKey(),
                'expires_at' => now()->addDays(self::INVITE_DAYS),
            ]);
        });

        static::mail($email, new TeamInvitationNotice($store, $inviter, route('team.invite', $token)));

        return self::INVITED;
    }

    /**
     * Convite válido pelo código do link.
     */
    public static function findInvitation(string $token): ?StoreInvitation
    {
        return StoreInvitation::query()
            ->with('store')
            ->where('token_hash', StoreInvitation::hashToken($token))
            ->pending()
            ->first();
    }

    public static function accept(StoreInvitation $invitation, User $user): void
    {
        DB::transaction(function () use ($invitation, $user) {
            $store = $invitation->store;

            if (! $store->users()->whereKey($user->getKey())->exists()) {
                $store->users()->attach($user, ['role' => StoreRole::Staff->value]);
            }

            $invitation->forceFill(['accepted_at' => now()])->save();
        });
    }

    /**
     * Tira alguém da equipe. O(a) dono(a) não pode ser removido(a) por aqui.
     */
    public static function remove(Store $store, User $user): void
    {
        if ($user->isOwnerOf($store)) {
            throw ValidationException::withMessages(['member' => 'O(a) dono(a) da loja não pode ser removido(a).']);
        }

        $store->users()->detach($user);
    }

    protected static function forgetInvites(Store $store, string $email): void
    {
        StoreInvitation::query()->where('store_id', $store->getKey())->where('email', $email)->whereNull('accepted_at')->delete();
    }

    protected static function mail(string $email, TeamInvitationNotice $notice): void
    {
        try {
            Notification::route('mail', $email)->notifyNow($notice);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
