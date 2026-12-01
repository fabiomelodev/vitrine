@php
    use App\Support\ServerChecks;

    $styles = [
        ServerChecks::OK => ['#E3EFE6', '#1E5A33', '✓', 'OK'],
        ServerChecks::WARNING => ['#F6EAD7', '#5C3A10', '!', 'Atenção'],
        ServerChecks::PROBLEM => ['#FBF1EF', '#8A2F22', '✗', 'Corrigir'],
    ];
@endphp
<x-filament-panels::page>
    <div style="display: flex; flex-direction: column; gap: 1.5rem; max-width: 900px">
        <div style="padding: 1rem 1.25rem; border-radius: .75rem; background: {{ $styles[$summary][0] }}; color: {{ $styles[$summary][1] }}; font-size: .9375rem">
            @if ($summary === ServerChecks::OK)
                <strong>Tudo certo.</strong> O servidor está configurado para produção.
            @elseif ($summary === ServerChecks::WARNING)
                <strong>Quase lá.</strong> Há itens de atenção abaixo.
            @else
                <strong>Há itens para corrigir</strong> antes de abrir para os lojistas.
            @endif
            <span style="opacity: .8"> Recarregue esta página depois de cada ajuste.</span>
        </div>

        <x-filament::section>
            <div style="display: flex; flex-direction: column">
                @foreach ($checks as $check)
                    @php [$bg, $fg, $icon, $text] = $styles[$check['status']]; @endphp
                    <div style="display: flex; gap: 1rem; align-items: flex-start; padding: 1rem 0; border-top: {{ $loop->first ? '0' : '1px solid color-mix(in oklab, currentColor 10%, transparent)' }}">
                        <span aria-hidden="true" style="flex: 0 0 auto; width: 2rem; height: 2rem; border-radius: 999px; display: flex; align-items: center; justify-content: center; font-weight: 700; background: {{ $bg }}; color: {{ $fg }}">{{ $icon }}</span>
                        <div style="flex: 1; min-width: 0; display: flex; flex-direction: column; gap: .25rem">
                            <div style="display: flex; gap: .5rem; align-items: center; flex-wrap: wrap">
                                <strong style="font-size: .9375rem">{{ $check['label'] }}</strong>
                                <span style="font-size: .75rem; font-weight: 600; padding: .125rem .5rem; border-radius: 999px; background: {{ $bg }}; color: {{ $fg }}">{{ $text }}</span>
                            </div>
                            <span style="font-size: .875rem; opacity: .85">{{ $check['detail'] }}</span>
                            @if ($check['fix'])
                                <span style="font-size: .8125rem; overflow-wrap: anywhere"><strong>Como resolver:</strong> {{ $check['fix'] }}</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Tarefa do cron" description="Cadastre no painel da hospedagem (Tarefas Cron / Cron Jobs), para rodar a cada minuto. O caminho abaixo é o deste servidor.">
            <div x-data="{ copied: false }" style="display: flex; flex-direction: column; gap: .75rem">
                <code style="display: block; padding: .75rem 1rem; border-radius: .5rem; background: color-mix(in oklab, currentColor 6%, transparent); font-size: .8125rem; overflow-wrap: anywhere">{{ $cronLine }}</code>
                <div>
                    <x-filament::button size="sm" color="gray" outlined
                        x-on:click="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($cronLine) }}); copied = true; setTimeout(() => copied = false, 2000)">
                        <span x-text="copied ? 'Copiado!' : 'Copiar'">Copiar</span>
                    </x-filament::button>
                </div>
                <span style="font-size: .8125rem; opacity: .75">Se a hospedagem pedir o caminho completo do PHP, use o do PHP 8.3 ou superior (ex.: /usr/local/bin/php ou /opt/cpanel/ea-php83/root/usr/bin/php). Se ela só permitir a cada 5 minutos, funciona do mesmo jeito.</span>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
