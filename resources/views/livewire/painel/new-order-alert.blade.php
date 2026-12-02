{{--
    Som de pedido novo. O navegador só libera áudio depois do primeiro clique/toque na página;
    por isso o som é "destravado" na primeira interação. A preferência (ligado/desligado) fica
    salva neste navegador.

    Push notification (botão de sino): o navegador pede permissão, o aparelho se inscreve
    (service worker /painel-sw.js) e o servidor manda o aviso pelo serviço de push do próprio
    navegador, que chega mesmo com o navegador fechado. Exige HTTPS (ou localhost).
    No iPhone, só funciona com o painel adicionado à tela de início.
    Sem push disponível, usa a notificação local (só com o painel aberto em alguma aba).
--}}
<div
    @if ($storeId) wire:poll.{{ \App\Livewire\Painel\NewOrderAlert::POLL_SECONDS }}s.keep-alive="check" @endif
    x-data="{
        on: true,
        ctx: null,
        perm: ('Notification' in window && window.isSecureContext) ? Notification.permission : 'unsupported',
        vapid: @js($vapidKey),
        pushOn: false,
        iosHint: false,
        title: document.title,
        unseen: 0,
        canPush() {
            return Boolean(this.vapid) && window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window
        },
        isIosBrowser() {
            return /iPhone|iPad|iPod/.test(navigator.userAgent) && ! window.navigator.standalone
        },
        key(base64) {
            const pad = '='.repeat((4 - base64.length % 4) % 4)
            const raw = atob((base64 + pad).replace(/-/g, '+').replace(/_/g, '/'))
            return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)))
        },
        async subscribe(test) {
            if (! this.canPush()) return false
            try {
                const reg = await navigator.serviceWorker.register('/painel-sw.js', { scope: '/painel' })
                await navigator.serviceWorker.ready
                let sub = await reg.pushManager.getSubscription()
                sub ??= await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: this.key(this.vapid) })
                this.pushOn = await $wire.subscribePush(sub.toJSON(), navigator.userAgent, test)
            } catch (e) {
                this.pushOn = false
            }
            return this.pushOn
        },
        wantsPush() {
            try { return localStorage.getItem('exibo-push') !== 'off' } catch (e) { return true }
        },
        changed() {
            window.dispatchEvent(new CustomEvent('exibo-push-changed'))
        },
        async enablePush() {
            try { localStorage.setItem('exibo-push', 'on') } catch (e) {}
            if (this.perm === 'default' || (this.perm === 'unsupported' && this.isIosBrowser())) return this.askPermission()
            if (this.perm === 'granted') await this.subscribe(true)
            this.changed()
        },
        init() {
            // Permissão já dada neste aparelho: renova a inscrição (e liga a quem está logado agora),
            // a não ser que a pessoa tenha removido este aparelho na página Notificações.
            if (this.perm === 'granted' && this.wantsPush()) this.subscribe(false)
            try { this.on = localStorage.getItem('exibo-order-sound') !== 'off' } catch (e) {}
            const unlock = () => this.audio()
            window.addEventListener('pointerdown', unlock, { once: true })
            window.addEventListener('keydown', unlock, { once: true })
            document.addEventListener('visibilitychange', () => {
                if (! document.hidden) { this.unseen = 0; document.title = this.title }
            })
        },
        audio() {
            try {
                this.ctx ??= new (window.AudioContext || window.webkitAudioContext)()
                if (this.ctx.state === 'suspended') this.ctx.resume()
            } catch (e) { this.ctx = null }
            return this.ctx
        },
        chime() {
            const ctx = this.audio()
            if (! ctx) return
            // Duas notas suaves, repetidas: dá para ouvir com a loja movimentada sem assustar.
            [[0, 880], [0.18, 1318.5], [0.7, 880], [0.88, 1318.5]].forEach(([at, freq]) => {
                const osc = ctx.createOscillator(), gain = ctx.createGain(), t = ctx.currentTime + at
                osc.type = 'sine'
                osc.frequency.value = freq
                gain.gain.setValueAtTime(0.0001, t)
                gain.gain.exponentialRampToValueAtTime(0.35, t + 0.02)
                gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.45)
                osc.connect(gain).connect(ctx.destination)
                osc.start(t)
                osc.stop(t + 0.5)
            })
        },
        askPermission() {
            if (this.perm === 'unsupported' && this.isIosBrowser()) { this.iosHint = true; this.changed(); return }
            if (this.perm !== 'default') return
            try { localStorage.setItem('exibo-push', 'on') } catch (e) {}
            Notification.requestPermission().then(async (result) => {
                this.perm = result
                // Com push: o servidor manda a notificação de teste. Sem push: notificação local.
                if (result === 'granted' && ! await this.subscribe(true)) {
                    new Notification('Notificações ativadas', { body: 'Você vai ser avisado(a) aqui quando chegar pedido novo, com o painel aberto em alguma aba.' })
                }
                this.changed()
            })
        },
        notify(detail) {
            // Com push ativo, o aviso já chega pelo service worker: não repete.
            if (this.pushOn || this.perm !== 'granted' || (! document.hidden && document.hasFocus())) return
            try {
                const n = new Notification(detail.title, { body: detail.body, icon: detail.icon || undefined, tag: detail.tag, renotify: true })
                n.onclick = () => { window.focus(); window.location.href = detail.url; n.close() }
            } catch (e) {}
        },
        ring(detail) {
            this.notify(detail)
            if (this.on) this.chime()
            if (document.hidden) {
                this.unseen += detail.count
                document.title = '(' + this.unseen + ') ' + (this.unseen === 1 ? 'Novo pedido!' : 'Pedidos novos!') + ' — ' + this.title
            }
        },
        toggle() {
            this.on = ! this.on
            try { localStorage.setItem('exibo-order-sound', this.on ? 'on' : 'off') } catch (e) {}
            if (this.on) this.chime()
        },
    }"
    x-on:exibo-new-order.window="ring($event.detail)"
    x-on:exibo-enable-push.window="enablePush()"
    style="display: flex; align-items: center; position: relative"
>
    @if ($storeId)
        <x-filament::icon-button
            x-show="perm === 'default' || (perm === 'unsupported' && isIosBrowser())"
            x-cloak
            x-on:click="askPermission()"
            icon="heroicon-o-bell-alert"
            color="warning"
            label="Ativar notificações de pedido novo"
            tooltip="Ativar notificação de pedido novo (chega mesmo com o navegador fechado)"
        />
        <div x-show="iosHint" x-cloak x-transition x-on:click.outside="iosHint = false"
            style="position: absolute; top: 100%; right: 0; z-index: 50; width: 270px; margin-top: .5rem; padding: .875rem 1rem; border-radius: .75rem; background: #fff; color: #1c1917; box-shadow: 0 10px 30px rgba(0,0,0,.15); font-size: .8125rem; line-height: 1.45">
            <strong style="display: block; margin-bottom: .25rem">Notificações no iPhone</strong>
            Toque em <strong>Compartilhar</strong> no Safari, depois em <strong>Adicionar à Tela de Início</strong>. Abra o painel pelo ícone criado e toque no sino de novo.
        </div>
        <x-filament::icon-button
            x-show="on"
            x-on:click="toggle()"
            icon="heroicon-o-speaker-wave"
            color="gray"
            label="Som de pedido novo ligado. Clique para desligar."
            tooltip="Som de pedido novo: ligado"
        />
        <x-filament::icon-button
            x-show="! on"
            x-cloak
            x-on:click="toggle()"
            icon="heroicon-o-speaker-x-mark"
            color="gray"
            label="Som de pedido novo desligado. Clique para ligar."
            tooltip="Som de pedido novo: desligado"
        />
    @endif
</div>
