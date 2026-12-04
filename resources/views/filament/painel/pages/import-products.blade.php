<x-filament-panels::page>
    @php
        $muted = 'opacity: .7; font-size: .8125rem';
        $card = 'border-radius: .75rem; padding: 1rem 1.25rem; background: color-mix(in oklab, currentColor 3%, transparent); border: 1px solid color-mix(in oklab, currentColor 10%, transparent); display: flex; flex-direction: column; gap: .25rem';
        $badges = [
            \App\Support\ProductSpreadsheet::CREATE => ['Novo', 'success'],
            \App\Support\ProductSpreadsheet::UPDATE => ['Atualizar', 'info'],
            \App\Support\ProductSpreadsheet::ERROR => ['Com erro', 'danger'],
        ];
    @endphp
    <div style="display: flex; flex-direction: column; gap: 1.5rem; max-width: 960px">

        {{-- Resultado --}}
        @if ($result)
            <x-filament::section>
                <div style="display: flex; flex-direction: column; gap: .75rem">
                    <strong style="font-size: 1.125rem">Pronto! {{ $result['created'] }} {{ $result['created'] === 1 ? 'produto criado' : 'produtos criados' }} e {{ $result['updated'] }} {{ $result['updated'] === 1 ? 'atualizado' : 'atualizados' }}.</strong>
                    @if ($result['created'] > 0)
                        <span>Os produtos novos estão <strong>ocultos da vitrine</strong> até você enviar as fotos. Abra cada um em Produtos, envie as fotos e ligue "Mostrar na vitrine".</span>
                    @endif
                    <div style="display: flex; gap: .5rem; flex-wrap: wrap">
                        <x-filament::button tag="a" :href="$productsUrl">Ver produtos</x-filament::button>
                        <x-filament::button color="gray" outlined wire:click="startOver">Importar outra planilha</x-filament::button>
                    </div>
                </div>
            </x-filament::section>

        {{-- Conferência --}}
        @elseif ($token)
            <x-filament::section heading="Confira antes de importar" :description="'Planilha: '.$fileName.'. Nada foi gravado ainda.'">
                <div style="display: flex; flex-direction: column; gap: 1rem">
                    <div style="display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(180px, 100%), 1fr))">
                        <div style="{{ $card }}"><span style="{{ $muted }}">Produtos novos</span><strong style="font-size: 1.75rem">{{ $counts['create'] }}</strong></div>
                        <div style="{{ $card }}"><span style="{{ $muted }}">Vão ser atualizados</span><strong style="font-size: 1.75rem">{{ $counts['update'] }}</strong></div>
                        <div style="{{ $card }}"><span style="{{ $muted }}">Com erro (ficam de fora)</span><strong style="font-size: 1.75rem; {{ $counts['error'] ? 'color: rgb(220 38 38)' : '' }}">{{ $counts['error'] }}</strong></div>
                    </div>

                    <div style="overflow-x: auto">
                        <table style="width: 100%; border-collapse: collapse; font-size: .875rem">
                            <thead>
                                <tr style="text-align: left; border-bottom: 1px solid color-mix(in oklab, currentColor 12%, transparent)">
                                    <th style="padding: .5rem .75rem .5rem 0">Linha</th>
                                    <th style="padding: .5rem .75rem .5rem 0">Produto</th>
                                    <th style="padding: .5rem .75rem .5rem 0">Preço</th>
                                    <th style="padding: .5rem .75rem .5rem 0">Variações</th>
                                    <th style="padding: .5rem 0">Situação</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($lines as $line)
                                    @php [$label, $color] = $badges[$line['action']]; $d = $line['data']; @endphp
                                    <tr style="border-bottom: 1px solid color-mix(in oklab, currentColor 8%, transparent); vertical-align: top">
                                        <td style="padding: .625rem .75rem .625rem 0; {{ $muted }}">{{ $line['row'] }}</td>
                                        <td style="padding: .625rem .75rem .625rem 0">
                                            <strong style="font-weight: 600">{{ $line['name'] }}</strong>
                                            @if ($d['category'])<span style="display: block; {{ $muted }}">{{ $d['category'] }}</span>@endif
                                            @foreach ($line['errors'] as $error)
                                                <span style="display: block; color: rgb(220 38 38); font-size: .8125rem">{{ $error }}</span>
                                            @endforeach
                                            @foreach ($line['notes'] as $note)
                                                <span style="display: block; {{ $muted }}">{{ $note }}</span>
                                            @endforeach
                                        </td>
                                        <td style="padding: .625rem .75rem .625rem 0; white-space: nowrap">
                                            {{ $d['price'] !== null ? \App\Support\Format::money($d['price']) : 'mantém' }}
                                            @if ($d['compare_at_price'])<span style="display: block; {{ $muted }}; text-decoration: line-through">{{ \App\Support\Format::money($d['compare_at_price']) }}</span>@endif
                                        </td>
                                        <td style="padding: .625rem .75rem .625rem 0; {{ $muted }}">
                                            {{ collect([implode(', ', $d['colors']), implode(', ', $d['sizes'])])->filter()->implode(' · ') ?: '—' }}
                                        </td>
                                        <td style="padding: .625rem 0"><x-filament::badge :color="$color">{{ $label }}</x-filament::badge></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($hidden > 0)
                        <span style="{{ $muted }}">E mais {{ $hidden }} {{ $hidden === 1 ? 'linha' : 'linhas' }} sem problemas.</span>
                    @endif

                    <div style="display: flex; gap: .5rem; flex-wrap: wrap; align-items: center">
                        <x-filament::button wire:click="import" wire:loading.attr="disabled" wire:target="import" :disabled="$counts['create'] + $counts['update'] === 0">
                            <span wire:loading.remove wire:target="import">Importar {{ $counts['create'] + $counts['update'] }} {{ $counts['create'] + $counts['update'] === 1 ? 'produto' : 'produtos' }}</span>
                            <span wire:loading wire:target="import">Importando…</span>
                        </x-filament::button>
                        <x-filament::button color="gray" outlined wire:click="startOver">Cancelar e enviar outra</x-filament::button>
                        @if ($counts['error'])
                            <span style="{{ $muted }}">As linhas com erro ficam de fora. Corrija na planilha e envie de novo depois.</span>
                        @endif
                    </div>
                </div>
            </x-filament::section>

        {{-- Envio --}}
        @else
            <x-filament::section heading="1. Baixe o modelo" description="Uma linha por produto. Cores e tamanhos separados por vírgula: todas as combinações são criadas.">
                <div style="display: flex; flex-direction: column; gap: .75rem">
                    <div style="display: flex; gap: .5rem; flex-wrap: wrap">
                        <x-filament::button icon="heroicon-o-arrow-down-tray" wire:click="downloadTemplate">Baixar modelo (.xlsx)</x-filament::button>
                        <x-filament::button color="gray" outlined icon="heroicon-o-table-cells" wire:click="downloadProducts">Baixar meus produtos</x-filament::button>
                    </div>
                    <span style="{{ $muted }}">
                        "Baixar meus produtos" gera a planilha com o que já está cadastrado: é o jeito mais rápido de mudar preços de várias peças de uma vez.
                        Abre no Excel, no Google Planilhas e no celular.
                    </span>
                </div>
            </x-filament::section>

            <x-filament::section heading="2. Envie a planilha preenchida" description="Você confere tudo antes de gravar.">
                <div style="display: flex; flex-direction: column; gap: .75rem">
                    <form wire:submit="analyze" style="display: flex; flex-direction: column; gap: .75rem">
                        {{ $this->form }}
                        <div>
                            <x-filament::button type="submit" icon="heroicon-o-magnifying-glass" wire:loading.attr="disabled" wire:target="analyze,data.spreadsheet">
                                <span wire:loading.remove wire:target="analyze">Conferir planilha</span>
                                <span wire:loading wire:target="analyze">Lendo a planilha…</span>
                            </x-filament::button>
                        </div>
                    </form>
                    <ul style="margin: 0; padding-left: 1.125rem; display: flex; flex-direction: column; gap: .25rem; font-size: .875rem">
                        <li><strong>Produto que já existe</strong> (mesmo código ou mesmo nome) é atualizado. Célula vazia mantém o que já está cadastrado.</li>
                        <li><strong>Produtos novos entram ocultos</strong> da vitrine até você enviar as fotos.</li>
                        <li>Categorias que não existem são criadas.</li>
                        @if ($limit)
                            <li>Seu plano permite até {{ $limit }} produtos.</li>
                        @endif
                    </ul>
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
