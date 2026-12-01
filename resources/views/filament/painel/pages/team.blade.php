<x-filament-panels::page>
    @php
        $row = 'display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: center; justify-content: space-between; padding: .875rem 0; border-top: 1px solid color-mix(in oklab, currentColor 10%, transparent)';
        $who = 'display: flex; flex-direction: column; gap: .125rem; min-width: 0; font-size: .875rem';
        $muted = 'opacity: .7; font-size: .8125rem; overflow-wrap: anywhere';
    @endphp
    <div style="display: flex; flex-direction: column; gap: 1.5rem; max-width: 720px">
        <x-filament::section heading="Convidar pessoa" description="A equipe vê e atende os pedidos, cadastra produtos, categorias e banners e vê as métricas. Só você acessa a Assinatura, as Configurações da loja e esta página.">
            <form wire:submit="invite" style="display: flex; flex-direction: column; gap: .75rem">
                <div style="display: flex; flex-wrap: wrap; gap: .75rem; align-items: flex-start">
                    <div style="flex: 1 1 260px">
                        <x-filament::input.wrapper :valid="! $errors->has('email')">
                            <x-filament::input type="email" wire:model="email" placeholder="email@exemplo.com" aria-label="E-mail da pessoa" :disabled="$slotsLeft === 0" />
                        </x-filament::input.wrapper>
                        @error('email')<span style="display: block; margin-top: .25rem; color: rgb(220 38 38); font-size: .8rem">{{ $message }}</span>@enderror
                    </div>
                    <x-filament::button type="submit" :disabled="$slotsLeft === 0" wire:loading.attr="disabled" wire:target="invite">Enviar convite</x-filament::button>
                </div>
                <span style="{{ $muted }}">
                    @if ($slotsLeft === 0)
                        Limite de {{ $max }} pessoas na equipe atingido. Remova alguém ou cancele um convite para chamar outra pessoa.
                    @else
                        {{ $slotsLeft }} de {{ $max }} {{ $slotsLeft === 1 ? 'vaga livre' : 'vagas livres' }} na equipe (convites pendentes contam).
                        Quem já tem conta entra direto; quem não tem recebe um link para criar a senha.
                    @endif
                </span>
            </form>
        </x-filament::section>

        <x-filament::section heading="Pessoas com acesso">
            <div>
                @foreach ($members as $i => $member)
                    @php $isOwner = $member->pivot->role === \App\Enums\StoreRole::Owner->value; @endphp
                    <div style="{{ $row }}{{ $i === 0 ? '; border-top: 0; padding-top: 0' : '' }}">
                        <span style="{{ $who }}">
                            <strong style="font-weight: 600">{{ $member->name }}{{ $member->getKey() === $me ? ' (você)' : '' }}</strong>
                            <span style="{{ $muted }}">{{ $member->email }}</span>
                        </span>
                        <span style="display: flex; gap: .5rem; align-items: center">
                            <x-filament::badge :color="$isOwner ? 'primary' : 'gray'">{{ $isOwner ? 'Dono(a)' : 'Equipe' }}</x-filament::badge>
                            @unless ($isOwner)
                                <x-filament::button size="sm" color="danger" outlined
                                    wire:click="removeMember({{ $member->getKey() }})"
                                    wire:confirm="Remover {{ $member->name }} da equipe? A pessoa deixa de acessar esta loja na hora.">Remover</x-filament::button>
                            @endunless
                        </span>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        @if ($invitations->isNotEmpty())
            <x-filament::section heading="Convites enviados" description="Aguardando a pessoa criar a senha.">
                <div>
                    @foreach ($invitations as $i => $invite)
                        @php $expired = $invite->expires_at->isPast(); @endphp
                        <div style="{{ $row }}{{ $i === 0 ? '; border-top: 0; padding-top: 0' : '' }}">
                            <span style="{{ $who }}">
                                <strong style="font-weight: 600; overflow-wrap: anywhere">{{ $invite->email }}</strong>
                                <span style="{{ $muted }}">{{ $expired ? 'Expirou em '.$invite->expires_at->format('d/m/Y') : 'Vale até '.$invite->expires_at->format('d/m/Y') }}</span>
                            </span>
                            <span style="display: flex; gap: .5rem; align-items: center">
                                @if ($expired)
                                    <x-filament::badge color="warning">Expirado</x-filament::badge>
                                @endif
                                <x-filament::button size="sm" color="gray" outlined wire:click="resend({{ $invite->getKey() }})">Reenviar</x-filament::button>
                                <x-filament::button size="sm" color="danger" outlined wire:click="cancelInvite({{ $invite->getKey() }})"
                                    wire:confirm="Cancelar o convite para {{ $invite->email }}?">Cancelar</x-filament::button>
                            </span>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
