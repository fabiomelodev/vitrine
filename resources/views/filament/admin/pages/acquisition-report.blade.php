<x-filament-panels::page>
    <p style="margin: 0; font-size: .875rem; opacity: .75">
        Visitas são pessoas que abriram o site da plataforma (cada pessoa conta uma vez por dia; robôs e quem está logado não contam).
        A origem vem do link ou, quando o link não diz, do app em que ele foi aberto (o Instagram, por exemplo, se identifica sozinho).
        A conta nova fica com a primeira origem da pessoa nos últimos 60 dias. Contas criadas antes do rastreio aparecem em "Antes do rastreio".
    </p>

    {{ $this->table }}

    <x-filament::section heading="Links para divulgar" description="Use o link de cada lugar para saber exatamente de onde veio cada visita.">
        <x-slot name="afterHeader">
            <x-filament::button tag="a" :href="$channelsUrl" color="gray" size="sm" icon="heroicon-o-megaphone">Gerenciar canais</x-filament::button>
        </x-slot>
        <div style="display: grid; gap: .5rem">
            @forelse ($shareLinks as $label => $url)
                <div style="display: flex; gap: .75rem; align-items: center; flex-wrap: wrap; font-size: .875rem">
                    <strong style="min-width: 8rem">{{ $label }}</strong>
                    <input type="text" readonly value="{{ $url }}" onclick="this.select()"
                        style="flex: 1; min-width: 16rem; padding: .375rem .625rem; border: 1px solid rgba(0,0,0,.15); border-radius: .5rem; background: transparent; font-family: monospace; font-size: .8125rem">
                </div>
            @empty
                <p style="margin: 0; font-size: .875rem; opacity: .75">Nenhum canal na lista. Cadastre em "Gerenciar canais".</p>
            @endforelse
        </div>
    </x-filament::section>
</x-filament-panels::page>
