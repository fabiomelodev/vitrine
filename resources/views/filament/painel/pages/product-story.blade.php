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
                    @php
                        $themes = [
                            'claro' => ['Claro', 'Fundo creme', '<rect width="36" height="64" rx="5" fill="#F5F3EF" stroke="#D9D2C7"/><rect x="5" y="12" width="26" height="30" rx="3" fill="#C9B79C"/><rect x="9" y="47" width="18" height="3" rx="1.5" fill="#1C1A17"/><rect x="12" y="53" width="12" height="4" rx="2" fill="#1C1A17"/>'],
                            'escuro' => ['Escuro', 'Fundo grafite', '<rect width="36" height="64" rx="5" fill="#1C1A17"/><rect x="5" y="12" width="26" height="30" rx="3" fill="#8C7A62"/><rect x="9" y="47" width="18" height="3" rx="1.5" fill="#F5F3EF"/><rect x="12" y="53" width="12" height="4" rx="2" fill="#F5F3EF"/>'],
                            'foto' => ['Foto inteira', 'A foto ocupa a tela', '<defs><linearGradient id="g-foto" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#B9A07E"/><stop offset=".6" stop-color="#6F5B45"/><stop offset="1" stop-color="#1C1A17"/></linearGradient></defs><rect width="36" height="64" rx="5" fill="url(#g-foto)"/><rect x="9" y="47" width="18" height="3" rx="1.5" fill="#fff"/><rect x="12" y="53" width="12" height="4" rx="2" fill="#fff"/>'],
                        ];
                        $fits = [
                            'inteira' => ['Foto inteira', 'Não corta nada. O espaço que sobra ganha a mesma foto desfocada.', '<rect width="36" height="44" rx="5" fill="#B9A9C9" opacity=".45"/><rect x="2" y="2" width="32" height="40" rx="4" fill="#9C8BB0" opacity=".35"/><rect x="5" y="12" width="26" height="20" rx="2" fill="#5E4A7A"/>'],
                            'preencher' => ['Preencher', 'Ocupa todo o espaço, mas pode cortar as bordas da foto.', '<rect width="36" height="44" rx="5" fill="#5E4A7A"/><path d="M4 4h6M4 4v6M32 4h-6M32 4v6M4 40h6M4 40v-6M32 40h-6M32 40v-6" stroke="#fff" stroke-width="1.6" stroke-linecap="round"/>'],
                        ];
                    @endphp
                    <style>
                        .ps-options { display: grid; gap: .5rem; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); }
                        .ps-option { position: relative; display: flex; align-items: center; gap: .75rem; width: 100%; padding: .625rem .75rem; text-align: left; border-radius: .75rem; cursor: pointer;
                            border: 1px solid color-mix(in oklab, currentColor 16%, transparent); background: color-mix(in oklab, currentColor 2%, transparent);
                            transition: border-color .15s, background-color .15s, box-shadow .15s; }
                        .ps-option:hover { border-color: color-mix(in oklab, currentColor 35%, transparent); background: color-mix(in oklab, currentColor 5%, transparent); }
                        .ps-option:focus-visible { outline: 2px solid var(--primary-500, #78716c); outline-offset: 2px; }
                        .ps-option.is-active { border-color: var(--primary-600, #57534e); box-shadow: 0 0 0 1px var(--primary-600, #57534e); background: color-mix(in oklab, var(--primary-500, #78716c) 8%, transparent); }
                        .ps-option svg.ps-thumb { flex: 0 0 auto; border-radius: 5px; }
                        .ps-option .ps-text { display: flex; flex-direction: column; gap: .125rem; min-width: 0; padding-right: 1.25rem; }
                        .ps-option .ps-title { font-size: .875rem; font-weight: 600; }
                        .ps-option .ps-hint { font-size: .75rem; opacity: .7; line-height: 1.35; }
                        .ps-option .ps-check { position: absolute; top: .5rem; right: .5rem; width: 1.125rem; height: 1.125rem; border-radius: 999px; border: 1.5px solid color-mix(in oklab, currentColor 30%, transparent); display: flex; align-items: center; justify-content: center; }
                        .ps-option.is-active .ps-check { background: var(--primary-600, #57534e); border-color: var(--primary-600, #57534e); color: #fff; }
                        .ps-option:not(.is-active) .ps-check svg { display: none; }
                    </style>

                    <div style="display: flex; flex-direction: column; gap: .5rem">
                        <span id="ps-modelo" style="{{ $label }}">Modelo</span>
                        <div class="ps-options" role="radiogroup" aria-labelledby="ps-modelo">
                            @foreach ($themes as $key => [$name, $hint, $svg])
                                <button type="button" role="radio" class="ps-option"
                                    x-on:click="theme = '{{ $key }}'"
                                    x-bind:class="{ 'is-active': theme === '{{ $key }}' }"
                                    x-bind:aria-checked="(theme === '{{ $key }}').toString()">
                                    <svg class="ps-thumb" width="27" height="48" viewBox="0 0 36 64" aria-hidden="true">{!! $svg !!}</svg>
                                    <span class="ps-text"><span class="ps-title">{{ $name }}</span><span class="ps-hint">{{ $hint }}</span></span>
                                    <span class="ps-check" aria-hidden="true"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"/></svg></span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div style="display: flex; flex-direction: column; gap: .5rem">
                        <span id="ps-ajuste" style="{{ $label }}">Ajuste da foto</span>
                        <div class="ps-options" role="radiogroup" aria-labelledby="ps-ajuste" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr))">
                            @foreach ($fits as $key => [$name, $hint, $svg])
                                <button type="button" role="radio" class="ps-option"
                                    x-on:click="fit = '{{ $key }}'"
                                    x-bind:class="{ 'is-active': fit === '{{ $key }}' }"
                                    x-bind:aria-checked="(fit === '{{ $key }}').toString()">
                                    <svg class="ps-thumb" width="36" height="44" viewBox="0 0 36 44" aria-hidden="true">{!! $svg !!}</svg>
                                    <span class="ps-text"><span class="ps-title">{{ $name }}</span><span class="ps-hint">{{ $hint }}</span></span>
                                    <span class="ps-check" aria-hidden="true"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"/></svg></span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    @if (count($photos) > 1)
                        <div style="display: flex; flex-direction: column; gap: .5rem">
                            <span style="{{ $label }}">Foto</span>
                            <div style="display: flex; gap: .5rem; flex-wrap: wrap">
                                @foreach ($photos as $p)
                                    <button type="button" x-on:click="photo = @js($p['full'])"
                                        x-bind:style="photo === @js($p['full']) ? 'outline: 3px solid var(--primary-600, #57534e); outline-offset: 2px' : 'opacity: .7'"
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
                    <li>O link já vai com <code>?utm_source=instagram</code>: as visitas que vierem dos stories aparecem em Métricas › Visitas.</li>
                </ol>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
