<x-filament-panels::page>
    @php
        $row = 'display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: center; justify-content: space-between; padding: .875rem 0; border-top: 1px solid color-mix(in oklab, currentColor 10%, transparent)';
        $muted = 'opacity: .7; font-size: .8125rem';
        $box = 'padding: .875rem 1rem; border-radius: .75rem; font-size: .875rem; line-height: 1.5';
    @endphp
    <div
        style="display: flex; flex-direction: column; gap: 1.5rem; max-width: 720px"
        x-on:exibo-push-removed.window="forget($event.detail.endpoint)"
        x-data="{
            perm: ('Notification' in window && window.isSecureContext) ? Notification.permission : 'unsupported',
            secure: window.isSecureContext,
            pushApi: 'serviceWorker' in navigator && 'PushManager' in window,
            ios: /iPhone|iPad|iPod/.test(navigator.userAgent) && ! window.navigator.standalone,
            endpoint: null,
            busy: false,
            async refresh() {
                this.perm = ('Notification' in window && window.isSecureContext) ? Notification.permission : 'unsupported'
                try {
                    const reg = this.pushApi ? await navigator.serviceWorker.getRegistration('/painel') : null
                    const sub = reg ? await reg.pushManager.getSubscription() : null
                    this.endpoint = sub ? sub.endpoint : null
                } catch (e) { this.endpoint = null }
            },
            enable() {
                this.busy = true
                window.dispatchEvent(new CustomEvent('exibo-enable-push'))
            },
            async forget(removed) {
                // Removeu o próprio aparelho: cancela também no navegador, para não voltar sozinho.
                if (! this.endpoint || removed !== this.endpoint) return
                try { localStorage.setItem('exibo-push', 'off') } catch (e) {}
                try {
                    const reg = await navigator.serviceWorker.getRegistration('/painel')
                    const sub = reg ? await reg.pushManager.getSubscription() : null
                    if (sub) await sub.unsubscribe()
                } catch (e) {}
                this.endpoint = null
            },
            init() {
                this.refresh()
                window.addEventListener('exibo-push-changed', async () => { this.busy = false; await this.refresh(); $wire.$refresh() })
            },
        }"
    >
        @unless ($configured)
            <div style="{{ $box }}; background: #F6EAD7; color: #5C3A10">
                O push ainda não está configurado no servidor. Enquanto isso, você recebe o som e o aviso na tela com o painel aberto.
            </div>
        @endunless

        <x-filament::section heading="Este aparelho" description="Ative em cada computador ou celular onde quer receber o aviso de pedido novo. Chega mesmo com o navegador fechado.">
            <div style="display: flex; flex-direction: column; gap: 1rem">
                {{-- Situação deste aparelho --}}
                <div x-show="endpoint && perm === 'granted'" x-cloak style="{{ $box }}; background: #E7F3EC; color: #1E5B3A">
                    <strong>Ativado neste aparelho.</strong> Use o botão abaixo para enviar um teste.
                </div>
                <div x-show="perm === 'denied'" x-cloak style="{{ $box }}; background: #FBF1EF; color: #8A2F22">
                    <strong>As notificações foram bloqueadas neste navegador.</strong>
                    Clique no cadeado (ou no ícone de configurações) ao lado do endereço do site, permita as notificações e recarregue a página.
                </div>
                <div x-show="perm === 'unsupported' && ios" x-cloak style="{{ $box }}; background: color-mix(in oklab, currentColor 5%, transparent)">
                    <strong>No iPhone:</strong> toque em <strong>Compartilhar</strong> no Safari, depois em <strong>Adicionar à Tela de Início</strong>.
                    Abra o painel pelo ícone criado e volte a esta página para ativar.
                </div>
                <div x-show="perm === 'unsupported' && ! ios && ! secure" x-cloak style="{{ $box }}; background: color-mix(in oklab, currentColor 5%, transparent)">
                    As notificações só funcionam no endereço seguro (https). Abra o painel pelo endereço com https.
                </div>
                <div x-show="perm === 'unsupported' && ! ios && secure" x-cloak style="{{ $box }}; background: color-mix(in oklab, currentColor 5%, transparent)">
                    Este navegador não aceita notificações. Use o Chrome, Edge, Firefox ou Safari atualizados.
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: .5rem">
                    <span x-show="(perm === 'default' || (perm === 'granted' && ! endpoint))" x-cloak>
                        <x-filament::button icon="heroicon-o-bell-alert" x-on:click="enable()" x-bind:disabled="busy">
                            <span x-text="busy ? 'Ativando…' : 'Ativar neste aparelho'">Ativar neste aparelho</span>
                        </x-filament::button>
                    </span>
                    <x-filament::button color="gray" outlined icon="heroicon-o-paper-airplane" wire:click="sendTest" wire:loading.attr="disabled" wire:target="sendTest">
                        Enviar notificação de teste
                    </x-filament::button>
                </div>
                <span style="{{ $muted }}">O teste vai para todos os seus aparelhos ativados. Para ver como chega com o navegador fechado, use o celular ou peça um pedido de teste.</span>
            </div>
        </x-filament::section>

        <x-filament::section heading="Meus aparelhos" description="Onde você recebe as notificações. Cada pessoa da equipe ativa nos próprios aparelhos.">
            @if ($devices->isNotEmpty())
                <div>
                    @foreach ($devices as $i => $device)
                        <div style="{{ $row }}{{ $i === 0 ? '; border-top: 0; padding-top: 0' : '' }}">
                            <span style="display: flex; flex-direction: column; gap: .125rem">
                                <strong style="font-weight: 600">
                                    {{ $device->deviceLabel() }}
                                    <x-filament::badge color="success" size="sm" style="display: inline-flex; margin-left: .375rem" x-show="endpoint === {{ \Illuminate\Support\Js::from($device->endpoint) }}" x-cloak>Este aparelho</x-filament::badge>
                                </strong>
                                <span style="{{ $muted }}">
                                    Ativado em {{ $device->created_at->format('d/m/Y') }}{{ $device->last_used_at ? ' · última notificação '.$device->last_used_at->diffForHumans() : ' · nenhuma notificação ainda' }}
                                </span>
                            </span>
                            <x-filament::button size="sm" color="danger" outlined
                                wire:click="removeDevice({{ $device->getKey() }})"
                                wire:confirm="Parar de enviar notificações para {{ $device->deviceLabel() }}?">Remover</x-filament::button>
                        </div>
                    @endforeach
                </div>
            @else
                <div style="padding: 1rem 0; text-align: center; font-size: .875rem; opacity: .7">Nenhum aparelho ativado ainda.</div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
