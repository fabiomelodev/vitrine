<x-site.layout title="Convite indisponível">
    <section class="s-section">
        <div class="s-wrap" style="max-width: 480px">
            <div class="s-head">
                <h1 class="s-title" style="font-size: clamp(30px, 6vw, 40px)">Este convite <span class="serif">não vale mais</span></h1>
                <p>{{ $reason ?? 'O link expirou, já foi usado ou foi cancelado pela loja. Peça um novo convite para quem chamou você.' }}</p>
                <p>Se você já aceitou o convite, é só <a href="{{ url('painel/login') }}" style="text-decoration: underline">entrar no painel</a>.</p>
            </div>
        </div>
    </section>
</x-site.layout>
