/*
 * Imagem para stories (1080×1920) desenhada no navegador, a partir dos dados do produto.
 * Usada na página "Imagem para stories" do painel do lojista.
 */
window.exiboStory = function (data, photos) {
    const W = 1080, H = 1920, PAD = 72;

    const THEMES = {
        claro: { bg: '#F5F3EF', card: '#E7E2DB', ink: '#1C1A17', muted: '#6B655C', sale: '#B0322A', chipBg: '#1C1A17', chipInk: '#F5F3EF' },
        escuro: { bg: '#1C1A17', card: '#2B2824', ink: '#F5F3EF', muted: '#B9B0A4', sale: '#F08C7E', chipBg: '#F5F3EF', chipInk: '#1C1A17' },
        foto: { bg: '#1C1A17', card: '#2B2824', ink: '#FFFFFF', muted: 'rgba(255,255,255,.78)', sale: '#FFB4A8', chipBg: '#FFFFFF', chipInk: '#1C1A17' },
    };

    const money = (v) => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v);
    const cache = {};

    const loadImage = (src) => {
        if (! src) return Promise.resolve(null);
        cache[src] ??= new Promise((resolve) => {
            const img = new Image();
            img.onload = () => resolve(img);
            img.onerror = () => resolve(null);
            img.src = src;
        });
        return cache[src];
    };

    const roundRect = (ctx, x, y, w, h, r) => {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    };

    // Recorta a foto para preencher a área (como object-fit: cover).
    const drawCover = (ctx, img, x, y, w, h) => {
        const scale = Math.max(w / img.width, h / img.height);
        const sw = w / scale, sh = h / scale;
        ctx.drawImage(img, (img.width - sw) / 2, (img.height - sh) / 2, sw, sh, x, y, w, h);
    };

    // Foto inteira (como object-fit: contain), centralizada na área.
    const drawContain = (ctx, img, x, y, w, h) => {
        const scale = Math.min(w / img.width, h / img.height);
        const dw = img.width * scale, dh = img.height * scale;
        ctx.drawImage(img, x + (w - dw) / 2, y + (h - dh) / 2, dw, dh);
    };

    // Fundo desfocado com a própria foto, igual ao banner da vitrine.
    const drawBlurred = (ctx, img, x, y, w, h) => {
        ctx.save();
        ctx.beginPath();
        ctx.rect(x, y, w, h);
        ctx.clip();

        if (typeof ctx.filter === 'string') {
            // Navegadores atuais: desfoque de verdade (ampliado para não clarear as bordas).
            ctx.filter = 'blur(48px) saturate(1.15)';
            drawCover(ctx, img, x - w * 0.1, y - h * 0.1, w * 1.2, h * 1.2);
            ctx.filter = 'none';
        } else {
            // iPhones antigos sem filtro no canvas: reduz bastante e amplia de novo.
            const small = document.createElement('canvas');
            small.width = Math.max(6, Math.round(w / 64));
            small.height = Math.max(6, Math.round(h / 64));
            const sctx = small.getContext('2d');
            sctx.imageSmoothingQuality = 'high';
            drawCover(sctx, img, 0, 0, small.width, small.height);
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(small, x - w * 0.05, y - h * 0.05, w * 1.1, h * 1.1);
        }

        ctx.fillStyle = 'rgba(0, 0, 0, .35)';
        ctx.fillRect(x, y, w, h);
        ctx.restore();
    };

    const wrap = (ctx, text, maxWidth, maxLines) => {
        const words = String(text).split(/\s+/);
        const lines = [];
        let line = '';
        for (const word of words) {
            const test = line ? line + ' ' + word : word;
            if (ctx.measureText(test).width > maxWidth && line) {
                lines.push(line);
                line = word;
            } else {
                line = test;
            }
        }
        if (line) lines.push(line);
        if (lines.length > maxLines) {
            lines.length = maxLines;
            let last = lines[maxLines - 1];
            while (ctx.measureText(last + '…').width > maxWidth && last.length > 1) last = last.slice(0, -1);
            lines[maxLines - 1] = last.trimEnd() + '…';
        }
        return lines;
    };

    return {
        data,
        photos,
        photo: photos[0] ? photos[0].full : null,
        theme: 'claro',
        fit: 'inteira',
        showSizes: true,
        busy: false,
        ready: false,
        canShare: false,

        async init() {
            try {
                await Promise.all([
                    document.fonts.load('600 60px "DM Sans"'),
                    document.fonts.load('400 84px "Instrument Serif"'),
                ]);
            } catch (e) {}

            await this.draw();
            this.ready = true;

            try {
                const probe = new File([new Blob()], 'x.png', { type: 'image/png' });
                this.canShare = !! (navigator.canShare && navigator.canShare({ files: [probe] }));
            } catch (e) { this.canShare = false; }

            ['theme', 'photo', 'showSizes', 'fit'].forEach((key) => this.$watch(key, () => this.draw()));
        },

        async draw() {
            const canvas = this.$refs.canvas;
            const ctx = canvas.getContext('2d');
            const t = THEMES[this.theme];
            const [img, logo] = await Promise.all([loadImage(this.photo), loadImage(this.data.logo)]);
            const full = this.theme === 'foto';

            ctx.clearRect(0, 0, W, H);
            ctx.fillStyle = t.bg;
            ctx.fillRect(0, 0, W, H);
            ctx.textAlign = 'center';
            ctx.textBaseline = 'alphabetic';

            // Foto
            const photo = full ? { x: 0, y: 0, w: W, h: H } : { x: PAD, y: 290, w: W - PAD * 2, h: 960 };
            ctx.save();
            if (! full) { roundRect(ctx, photo.x, photo.y, photo.w, photo.h, 40); ctx.clip(); }
            ctx.fillStyle = t.card;
            ctx.fillRect(photo.x, photo.y, photo.w, photo.h);
            if (img && this.fit === 'preencher') {
                drawCover(ctx, img, photo.x, photo.y, photo.w, photo.h);
            } else if (img) {
                // Foto inteira, sem cortar; o espaço que sobra recebe a mesma foto desfocada.
                drawBlurred(ctx, img, photo.x, photo.y, photo.w, photo.h);
                const area = full ? { x: 0, y: 300, w: W, h: 960 } : photo;
                drawContain(ctx, img, area.x, area.y, area.w, area.h);
            } else {
                ctx.fillStyle = t.muted;
                ctx.font = '500 44px "DM Sans", sans-serif';
                ctx.fillText('Produto sem foto', W / 2, photo.y + photo.h / 2);
            }
            ctx.restore();

            if (full) {
                // Escurece em cima e embaixo para o texto ficar legível.
                const top = ctx.createLinearGradient(0, 0, 0, 420);
                top.addColorStop(0, 'rgba(0,0,0,.55)');
                top.addColorStop(1, 'rgba(0,0,0,0)');
                ctx.fillStyle = top;
                ctx.fillRect(0, 0, W, 420);
                const bottom = ctx.createLinearGradient(0, 1050, 0, H);
                bottom.addColorStop(0, 'rgba(0,0,0,0)');
                bottom.addColorStop(0.45, 'rgba(0,0,0,.6)');
                bottom.addColorStop(1, 'rgba(0,0,0,.88)');
                ctx.fillStyle = bottom;
                ctx.fillRect(0, 1050, W, H - 1050);
            }

            // Logo ou nome da loja (abaixo da barra do Instagram)
            if (logo) {
                const maxW = 440, maxH = 120;
                const s = Math.min(maxW / logo.width, maxH / logo.height, 1);
                const lw = logo.width * s, lh = logo.height * s;
                if (full) {
                    ctx.fillStyle = 'rgba(255,255,255,.92)';
                    roundRect(ctx, (W - lw) / 2 - 28, 200 - lh / 2 - 18, lw + 56, lh + 36, 24);
                    ctx.fill();
                }
                ctx.drawImage(logo, (W - lw) / 2, 200 - lh / 2, lw, lh);
            } else {
                ctx.fillStyle = t.ink;
                ctx.font = '400 84px "Instrument Serif", Georgia, serif';
                ctx.fillText(wrap(ctx, this.data.storeName, W - PAD * 2, 1)[0], W / 2, 230);
            }

            // Selo de promoção
            if (this.data.compare && this.data.compare > this.data.price) {
                const off = Math.round((1 - this.data.price / this.data.compare) * 100);
                const label = '-' + off + '%';
                ctx.font = '700 44px "DM Sans", sans-serif';
                const bw = ctx.measureText(label).width + 56;
                const bx = full ? PAD : photo.x + 32, by = full ? 320 : photo.y + 32;
                ctx.fillStyle = t.sale === '#FFB4A8' ? '#B0322A' : t.sale;
                roundRect(ctx, bx, by, bw, 80, 40);
                ctx.fill();
                ctx.fillStyle = '#FFFFFF';
                ctx.textAlign = 'left';
                ctx.fillText(label, bx + 28, by + 56);
                ctx.textAlign = 'center';
            }

            // Nome, preço e tamanhos
            let y = full ? 1300 : 1345;
            ctx.fillStyle = t.ink;
            ctx.font = '600 60px "DM Sans", sans-serif';
            for (const line of wrap(ctx, this.data.name, W - PAD * 2, 2)) {
                ctx.fillText(line, W / 2, y);
                y += 72;
            }

            y += 40;
            const price = money(this.data.price);
            ctx.font = '600 104px "DM Sans", sans-serif';
            if (this.data.compare && this.data.compare > this.data.price) {
                const old = money(this.data.compare);
                const pw = ctx.measureText(price).width;
                ctx.font = '400 52px "DM Sans", sans-serif';
                const ow = ctx.measureText(old).width;
                const gap = 32, total = ow + gap + pw, start = (W - total) / 2;
                ctx.fillStyle = t.muted;
                ctx.textAlign = 'left';
                ctx.fillText(old, start, y);
                ctx.fillRect(start, y - 17, ow, 4);
                ctx.fillStyle = t.ink;
                ctx.font = '600 104px "DM Sans", sans-serif';
                ctx.fillText(price, start + ow + gap, y);
                ctx.textAlign = 'center';
            } else {
                ctx.fillText(price, W / 2, y);
            }

            if (this.showSizes && this.data.sizes.length) {
                y += 72;
                ctx.fillStyle = t.muted;
                ctx.font = '500 40px "DM Sans", sans-serif';
                ctx.fillText(wrap(ctx, 'Tamanhos: ' + this.data.sizes.join(' · '), W - PAD * 2, 1)[0], W / 2, y);
            }

            // Endereço da loja (o lojista coloca o adesivo de link do Instagram perto)
            y += 76;
            ctx.fillStyle = t.muted;
            ctx.font = '500 34px "DM Sans", sans-serif';
            ctx.fillText('Peça pelo link', W / 2, y);
            y += 24;
            ctx.font = '600 38px "DM Sans", sans-serif';
            const label = wrap(ctx, this.data.link, W - PAD * 2 - 80, 1)[0];
            const cw = Math.min(ctx.measureText(label).width + 80, W - PAD * 2);
            ctx.fillStyle = t.chipBg;
            roundRect(ctx, (W - cw) / 2, y, cw, 88, 44);
            ctx.fill();
            ctx.fillStyle = t.chipInk;
            ctx.fillText(label, W / 2, y + 58);
        },

        blob() {
            return new Promise((resolve) => this.$refs.canvas.toBlob(resolve, 'image/png'));
        },

        async download() {
            this.busy = true;
            const blob = await this.blob();
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = this.data.fileName;
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(a.href), 2000);
            this.busy = false;
        },

        async share() {
            this.busy = true;
            try {
                const file = new File([await this.blob()], this.data.fileName, { type: 'image/png' });
                await navigator.share({ files: [file] });
            } catch (e) {
                // Cancelado pela pessoa ou sem suporte: oferece o download.
                if (e && e.name !== 'AbortError') await this.download();
            }
            this.busy = false;
        },
    };
};
