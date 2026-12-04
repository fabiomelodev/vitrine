<x-filament-panels::page>
    {{-- Fontes da vitrine, para a imagem ter a mesma cara da loja --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&family=Instrument+Serif&display=swap">
    <script src="{{ asset('js/story-maker.js') }}?v={{ @filemtime(public_path('js/story-maker.js')) ?: 1 }}"></script>

    @php
        $muted = 'opacity: .7; font-size: .8125rem';
        $label = 'font-size: .875rem; font-weight: 600';
    @endphp

    <div x-data="exiboStory(@js($storyData), @js($photos))"
         style="display: grid; gap: 1.5rem; grid-template-columns: repeat(auto-fit, minmax(min(300px, 100%), 1fr)); align-items: start; max-width: 960px">

        {{-- Prévia --}}
        <div style="display: flex; flex-direction: column; align-items: center; gap: .75rem">
            <div style="position: relative; width: 100%; max-width: 340px; aspect-ratio: 9 / 16; border-radius: 1rem; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,.15); background: color-mix(in oklab, currentColor 6%, transparent)">
                <canvas x-ref="canvas" width="1080" height="1920" style="width: 100%; height: 100%; display: block"></canvas>
                <div x-show="! ready" style="position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-size: .875rem; opacity: .7">Montando a imagem…</div>
            </div>
            <span style="{{ $muted }}">1080 × 1920 px, tamanho dos stories</span>
        </div>

        {{-- Opções --}}
        <div style="display: flex; flex-direction: column; gap: 1.25rem">
            <x-filament::section>
                <div style="display: flex; flex-direction: column; gap: 1.25rem">
                    <div style="display: flex; flex-direction: column; gap: .5rem">
                        <span style="{{ $label }}">Modelo</span>
                        <div style="display: flex; gap: .5rem; flex-wrap: wrap">
                            @foreach (['claro' => 'Claro', 'escuro' => 'Escuro', 'foto' => 'Foto inteira'] as $key => $name)
                                <button type="button" x-on:click="theme = '{{ $key }}'"
                                    x-bind:aria-pressed="(theme === '{{ $key }}').toString()"
                                    x-bind:style="theme === '{{ $key }}'
                                        ? 'background: var(--primary-600, #57534e); color: #fff; border-color: transparent'
                                        : ''"
                                    style="padding: .375rem .875rem; border-radius: .5rem; font-size: .875rem; font-weight: 600; border: 1px solid color-mix(in oklab, currentColor 20%, transparent); cursor: pointer">{{ $name }}</button>
                            @endforeach
                        </div>
                    </div>

                    <div style="display: flex; flex-direction: column; gap: .5rem">
                        <span style="{{ $label }}">Ajuste da foto</span>
                        <div style="display: flex; gap: .5rem; flex-wrap: wrap">
                            @foreach (['inteira' => 'Foto inteira (fundo desfocado)', 'preencher' => 'Preencher (pode cortar)'] as $key => $name)
                                <button type="button" x-on:click="fit = '{{ $key }}'"
                                    x-bind:aria-pressed="(fit === '{{ $key }}').toString()"
                                    x-bind:style="fit === '{{ $key }}'
                                        ? 'background: var(--primary-600, #57534e); color: #fff; border-color: transparent'
                                        : ''"
                                    style="padding: .375rem .875rem; border-radius: .5rem; font-size: .875rem; font-weight: 600; border: 1px solid color-mix(in oklab, currentColor 20%, transparent); cursor: pointer">{{ $name }}</button>
                            @endforeach
                        </div>
                    </div>

                    @if (count($photos) > 1)
                        <div style="display: flex; flex-direction: column; gap: .5rem">
                            <span style="{{ $label }}">Foto</span>
                            <div style="display: flex; gap: .5rem; flex-wrap: wrap">
                                @foreach ($photos as $p)
                                    <button type="button" x-on:click="photo = @js($p['full'])"
                                        x-bind:style="photo === @js($p['full']) ? 'outline: 3px solid var(--primary-500, #78716c); outline-offset: 2px' : 'opacity: .75'"
                                        style="width: 56px; height: 70px; border-radius: .5rem; overflow: hidden; padding: 0; border: 0; cursor: pointer; background: #eee">
                                        <img src="{{ $p['thumb'] ?? $p['full'] }}" alt="Usar esta foto" style="width: 100%; height: 100%; object-fit: cover">
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @elseif (count($photos) === 0)
                        <div style="padding: .75rem 1rem; border-radius: .75rem; background: #F6EAD7; color: #5C3A10; font-size: .875rem">
                            Este produto ainda não tem foto. <a href="{{ $editUrl }}" style="font-weight: 600; text-decoration: underline">Envie as fotos</a> para montar uma imagem bonita.
                        </div>
                    @endif

                    @if (count($storyData['sizes']))
                        <label style="display: flex; align-items: center; gap: .5rem; font-size: .875rem">
                            <input type="checkbox" x-model="showSizes"> Mostrar os tamanhos disponíveis
                        </label>
                    @endif

                    <div style="display: flex; gap: .5rem; flex-wrap: wrap">
                        <template x-if="canShare">
                            <x-filament::button icon="heroicon-o-share" x-on:click="share()" x-bind:disabled="busy || ! ready">Compartilhar</x-filament::button>
                        </template>
                        <x-filament::button x-bind:color="canShare ? 'gray' : 'primary'" icon="heroicon-o-arrow-down-tray" x-on:click="download()" x-bind:disabled="busy || ! ready">Baixar imagem</x-filament::button>
                    </div>
                </div>
            </x-filament::section>

            <x-filament::section heading="Como postar">
                <ol style="margin: 0; padding-left: 1.125rem; display: flex; flex-direction: column; gap: .5rem; font-size: .875rem">
                    <li>No celular, toque em <strong>Compartilhar</strong> e escolha o Instagram (ou baixe a imagem e abra nos stories).</li>
                    <li>Adicione o adesivo <strong>Link</strong> do Instagram com o link do produto:
                        <div x-data="{
                                copied: false,
                                text: @js($productUrl),
                                async copy() {
                                    try {
                                        await navigator.clipboard.writeText(this.text);
                                    } catch (e) {
                                        // Sem https (ex.: ambiente local) o navegador bloqueia a área de transferência: usa o jeito antigo.
                                        const field = document.createElement('textarea');
                                        field.value = this.text;
                                        field.setAttribute('readonly', '');
                                        field.style.position = 'fixed';
                                        field.style.opacity = '0';
                                        document.body.appendChild(field);
                                        field.select();
                                        document.execCommand('copy');
                                        field.remove();
                                    }
                                    this.copied = true;
                                    setTimeout(() => this.copied = false, 2000);
                                },
                            }" style="display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; margin-top: .375rem">
                            <code style="font-size: .75rem; overflow-wrap: anywhere; opacity: .8; user-select: all">{{ $productUrl }}</code>
                            <x-filament::button size="xs" color="gray" outlined x-on:click="copy()">
                                <span x-text="copied ? 'Copiado!' : 'Copiar link'">Copiar link</span>
                            </x-filament::button>
                        </div>
                    </li>
                    <li>O link já vai com <code>?origem=instagram</code>: as visitas que vierem dos stories aparecem em Métricas › Visitas.</li>
                </ol>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
