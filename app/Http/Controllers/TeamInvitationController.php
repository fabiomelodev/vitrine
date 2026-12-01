<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\StoreTeam;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

/**
 * Link do convite para a equipe: quem ainda não tem conta cria a senha aqui.
 */
class TeamInvitationController extends Controller
{
    public function show(string $token)
    {
        $invitation = StoreTeam::findInvitation($token);

        if (! $invitation) {
            return response()->view('team.invite-invalid', [], 404);
        }

        $store = $invitation->store;
        $user = Auth::user();

        // Já está logado com o e-mail convidado: entra direto na equipe.
        if ($user && strcasecmp($user->email, $invitation->email) === 0) {
            StoreTeam::accept($invitation, $user);

            return redirect()->to(url('painel/'.$store->slug));
        }

        // Criou a conta depois do convite: entra na equipe e faz login normalmente.
        if (! $user && ($existing = User::query()->where('email', $invitation->email)->first())) {
            StoreTeam::accept($invitation, $existing);

            return redirect()->to(url('painel/login'));
        }

        return view('team.invite', [
            'invitation' => $invitation,
            'store' => $store,
            'token' => $token,
            'otherUser' => $user,
        ]);
    }

    public function accept(Request $request, string $token)
    {
        $invitation = StoreTeam::findInvitation($token);

        if (! $invitation) {
            return response()->view('team.invite-invalid', [], 404);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'terms' => ['accepted'],
        ], [
            'name.required' => 'Informe seu nome.',
            'password.required' => 'Crie uma senha.',
            'password.confirmed' => 'As senhas não conferem.',
            'password.min' => 'A senha precisa ter pelo menos :min caracteres.',
            'terms.accepted' => 'Para entrar, aceite os termos.',
        ]);

        $user = User::query()->where('email', $invitation->email)->first();

        if (! $user) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $invitation->email,
                'password' => $data['password'],
                'terms_accepted_at' => now(),
            ]);
            // O e-mail foi confirmado ao abrir o link do convite.
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        StoreTeam::accept($invitation, $user);

        Auth::guard()->logout();
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->to(url('painel/'.$invitation->store->slug));
    }
}
