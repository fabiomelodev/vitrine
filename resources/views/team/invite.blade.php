<x-site.layout title="Convite para a equipe">
    <section class="s-section">
        <div class="s-wrap" style="max-width: 480px">
            <div style="display: flex; flex-direction: column; gap: 20px">
                <div class="s-head">
                    <span class="eyebrow">Convite</span>
                    <h1 class="s-title" style="font-size: clamp(30px, 6vw, 40px)">Entre na equipe da <span class="serif">{{ $store->name }}</span></h1>
                    <p>{{ $invitation->inviter?->name ?? 'A loja' }} chamou você para ajudar com os pedidos, os produtos e as métricas da vitrine.</p>
                </div>

                @if ($otherUser)
                    <div class="notice notice-amber">
                        Você está conectado(a) como <strong>{{ $otherUser->email }}</strong>, mas o convite é para <strong>{{ $invitation->email }}</strong>.
                        Saia dessa conta no painel e abra o link de novo, ou crie a conta do convite abaixo.
                    </div>
                @endif

                <form method="POST" action="{{ route('team.accept', $token) }}" style="display: flex; flex-direction: column; gap: 16px">
                    @csrf
                    <label class="field">E-mail
                        <input type="email" value="{{ $invitation->email }}" disabled>
                    </label>
                    <label class="field">Seu nome
                        <input type="text" name="name" value="{{ old('name') }}" required autocomplete="name" @error('name') aria-invalid="true" @enderror>
                        @error('name')<span class="error-text">{{ $message }}</span>@enderror
                    </label>
                    <label class="field">Crie uma senha
                        <input type="password" name="password" required autocomplete="new-password" @error('password') aria-invalid="true" @enderror>
                        @error('password')<span class="error-text">{{ $message }}</span>@enderror
                    </label>
                    <label class="field">Repita a senha
                        <input type="password" name="password_confirmation" required autocomplete="new-password">
                    </label>
                    <label class="check-row" style="font-weight: 400">
                        <input type="checkbox" name="terms" value="1" @checked(old('terms'))>
                        <span>Li e aceito os <a href="{{ url('termos') }}" target="_blank" style="text-decoration: underline">Termos de uso</a> e a <a href="{{ url('privacidade') }}" target="_blank" style="text-decoration: underline">Política de privacidade</a>.</span>
                    </label>
                    @error('terms')<span class="error-text" style="margin-top: -8px">{{ $message }}</span>@enderror
                    <button type="submit" class="btn btn-dark btn-lg btn-block">Aceitar e entrar</button>
                </form>
            </div>
        </div>
    </section>
</x-site.layout>
