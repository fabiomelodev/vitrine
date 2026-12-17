# ExiboMais — contexto do projeto

Leia este arquivo antes de trabalhar no projeto. Ele resume o que existe, as decisões já tomadas
e o que está pendente. Foi escrito em 08/12/2026, na passagem do Claude (Cowork) para o Claude Code.

---

## 1. O que é

SaaS de **catálogo online para lojas** (foco em roupas, mas serve para qualquer loja que vende pelo WhatsApp).
A loja cadastra os produtos; a cliente monta a sacola na vitrine e **o pedido é enviado pelo WhatsApp da loja**
(não existe checkout nem pagamento no site). O lojista paga uma **assinatura mensal** (Asaas).

- Nome da plataforma: **ExiboMais** (antes se chamava "Provador"; restos do nome antigo foram limpos).
  O nome vem sempre de `config('app.name')` / `APP_NAME` — nunca escreva "ExiboMais" fixo no código.
- Empresa: Single Temas (do dono do projeto, com um sócio).
- Produção: **https://exibomais.com.br** · Homologação: vitrine.singletemas.com.br
- Local: Laragon no Windows, pasta `C:\laragon\www\ct`, `https://ct.test` (ou http).
- Interface, textos, e-mails e mensagens de validação: **sempre em português do Brasil**, tom simples
  (o público é lojista, não técnico).

## 2. Stack

- PHP 8.3 · **Laravel 13** · **Livewire 4** · **Filament 5** · Alpine (o do Filament, com o plugin de máscara `x-mask`)
- Banco: MySQL (local e produção). Testes usam o banco de testes do `phpunit.xml`.
- Pacotes extras: `minishlink/web-push` (v10, push notification) e `openspout/openspout` (vem com o Filament; planilhas).
- CSS da vitrine e do site: arquivos próprios, **sem build** — `public/css/vitrine.css` e `public/css/site.css`
  (versionados pela data do arquivo no `<link>`). O painel usa o Filament padrão, com estilos inline nas views próprias.
- Laravel Boost instalado (`boost.json`, `CLAUDE.md`): use as ferramentas dele (banco, tinker, logs, docs).

## 3. Hospedagem (Hostinger compartilhada) — restrições importantes

- **Não há worker de fila.** Nada pode depender de `queue:work`. E-mails e notificações usam
  `notifyNow()` / `Notification::route(...)->notifyNow(...)`. Não use o importador nativo do Filament
  (usa fila) — por isso o import de planilha é próprio.
- **Não há WebSocket** (sem Reverb). O aviso de pedido novo no painel é por polling (15 s) + Web Push.
- `shell_exec` é desabilitado. No terminal do servidor, rode artisan assim:
  `php -d disable_functions= artisan <comando>`
- Cron: **só** `* * * * * cd /caminho && php artisan schedule:run >> /dev/null 2>&1`.
  A página **Admin › Status do servidor** mostra a linha exata e confere se o agendador está rodando
  (heartbeat a cada minuto em `routes/console.php`).
- E-mail: SMTP da Hostinger (`smtp.hostinger.com`, porta 465, `MAIL_SCHEME=smtps`).
- Deploy é manual (envio de arquivos + `vendor`). Depois de subir: `migrate`, `optimize:clear`.

## 4. Estrutura

Três áreas:

| Área | URL | Código |
|---|---|---|
| Site da plataforma | `/`, `/termos`, `/privacidade`, `/convite/{token}` | `SiteController`, `resources/views/site`, `components/site/layout` |
| Painel do lojista (Filament, multi-tenant por loja) | `/painel/{slug}` | `app/Filament/Painel`, `PainelPanelProvider` |
| Admin (super admin) | `/admin` | `app/Filament/Admin`, `AdminPanelProvider` |
| Vitrine da loja | `/{slug}`, `/{slug}/p/{produto}`, `/{slug}/sacola`, `/{slug}/pedido/{token}` | `StorefrontController`, `app/Livewire/Storefront`, `resources/views/storefront`, `components/storefront/layout` |

Slugs reservados (não podem virar endereço de loja): `Store::RESERVED_SLUGS`.

### Painel do lojista — menu (ordem definida em `PainelPanelProvider::navigationGroups`)
- Painel de controle (dashboard, botão "Ver meu catálogo")
- **Análise**: Métricas (abas Vendas, Visitas, Produtos e procura, Clientes)
- **Produtos e Mídias**: Pedidos, Produtos, Categorias, Cupons, Banners
- **Gestão**: Equipe (só dono)
- **Outros**: Notificações, Assinatura (só dono)
- Configurações da loja (menu do topo, só dono): abas Loja, Contato, Políticas, Pedidos, Divulgação

### Admin
Dashboard com widgets de assinaturas (MRR, testes terminando, atenção, pagamentos), Lojas, Usuários, Planos,
Depoimentos, Perguntas frequentes, Configurações (logo, dados da empresa, termos/LGPD, vitrine de exemplo,
Pixel/Analytics da plataforma), Status do servidor.

## 5. Funcionalidades e onde estão

**Pedidos e vitrine**
- Sacola na sessão (`App\Support\Cart`), pedido criado por `App\Actions\PlaceOrder` (preços sempre do banco),
  mensagem do WhatsApp montada ali. Aviso de pedido novo: `App\Actions\NotifyNewOrder`
  (sininho do Filament, Web Push, e-mail).
- Cupom de desconto: `Coupon` (%, valor fixo, pedido mínimo, limite de usos, datas), `App\Support\CartCoupon`
  (sessão), link `/{loja}?cupom=CODIGO`. O uso é contado com `lockForUpdate` no `PlaceOrder`.
- Tamanho esgotado tocável + "avise-me" pelo WhatsApp. Favoritos no navegador.
- Banner com imagem inteira e fundo desfocado (CSS `.banner-bg` / `.banner-front`).
- Ícone quadrado da loja (`stores.icon_path`) para favicon / link compartilhado; sem ícone usa a logo.

**Métricas** (`App\Support\StoreMetrics`, `VisitMetrics`, `CustomerMetrics`, `StorefrontTracker`)
- Eventos anônimos da vitrine em `storefront_events` (HMAC diário do visitante; ignora robôs e a equipe da loja;
  podados após 400 dias). Origem por `?utm_source=instagram` etc. (`?origem=` também vale).
- Resumo semanal por e-mail: `lojas:resumo-semanal` (segunda 8h). Opção de desligar no perfil da loja.

**Assinatura (Asaas API v3)** — `App\Services\Asaas\AsaasClient`, `app/Actions/Billing/*`
- Pix/boleto (`StartSubscription`, `billingType UNDEFINED`) ou cartão recorrente digitado no painel
  (`SetupCardBilling`). Dados do cartão nunca são gravados (só bandeira e 4 últimos dígitos).
- Webhook: `POST /webhooks/asaas` (`HandleAsaasWebhook`, token `ASAAS_WEBHOOK_TOKEN`).
  Eventos: pago, vencido, estorno/chargeback, cartão recusado, cobrança removida (`PAYMENT_DELETED`), assinatura removida.
- Regras de acesso em `Store::hasActiveAccess()` (tolerância `Store::GRACE_DAYS` = 5 dias).
- `ForgetMissingAsaasIds`: antes de assinar, confere se o cliente/assinatura guardados existem na conta do Asaas
  em uso (IDs do sandbox em produção causavam "cliente não informado") e recria se preciso. Também roda ao abrir a
  página Assinatura e apaga as cobranças em aberto da assinatura que não existe.
- Quem cancela durante o teste e assina de novo volta para o teste (`Store::hasTrialLeft()`), não vira "ativa".
- Falhas do Asaas ficam no log como **"Asaas recusou a requisição"** com os códigos de erro.
- E-mails de aviso: `SubscriptionMailer` + `SubscriptionNotice` (sem repetição via `subscription_notices`),
  comando diário `exibomais:avisos-assinatura` (9h).
- Diagnóstico do sandbox: `php artisan asaas:diagnostico`.

**Equipe** (`App\Support\StoreTeam`, página `Team`, convites em `store_invitations`)
- Até 4 pessoas além do dono. Equipe acessa pedidos, produtos, categorias, cupons, banners, métricas
  e notificações; não acessa Assinatura, Configurações e Equipe.

**Notificações para o lojista**
- Som + aviso na tela (`App\Livewire\Painel\NewOrderAlert`, polling 15 s).
- Web Push com chaves VAPID (`App\Support\PushNotifier`, service worker `public/painel-sw.js`,
  manifesto `/painel.webmanifest`, página "Notificações" para ativar e testar). Comandos `push:chaves`, `push:testar`.

**Ferramentas do lojista**
- Import/export de produtos por planilha (.xlsx/.csv): `App\Support\ProductSpreadsheet`, página `ImportProducts`.
  Atualiza por SKU ou nome; produtos novos entram ocultos até ter foto. Síncrono (sem fila).
- Imagem para stories (1080×1920) gerada no navegador: `public/js/story-maker.js`, página `ProductStory`.
- Pixel da Meta / GA4 por loja (`App\Support\StoreAnalytics`) e da plataforma (`App\Support\PlatformAnalytics`),
  com um componente único `resources/views/components/analytics-tags.blade.php`.

**Site**
- Página inicial com vitrine de exemplo (escolhida no admin), depoimentos e perguntas frequentes dinâmicos
  (`FaqSeeder` pode rodar em produção), botão fixo "Criar minha loja" no celular.
- **Origem dos cadastros** (`App\Support\SiteAcquisition`, middleware `TrackSiteVisit`, página do admin
  "Origem dos cadastros"): visitas anônimas ao site e ao cadastro em `site_visits` (uma por pessoa por dia, sem robôs
  e sem quem está logado) e a origem da conta em `users.signup_source`. A origem vem de `?utm_source=` (`?origem=` também vale)
  ou, sem parâmetro, do site anterior / app (o navegador do Instagram se identifica), com os mesmos nomes da vitrine.
  Fica num cookie por 60 dias (primeira origem; link com origem sempre vale). Inspirado no rastreio da ZunMoto.
  Canais de divulgação no admin (`AcquisitionChannel`, tela "Canais de divulgação"): nome + código do link
  (`?utm_source=codigo`); o relatório usa o nome do canal e lista os links dos canais ligados.

## 6. Decisões já tomadas (não mudar sem conversar)

- **Uma conta = uma loja.** `RegisterStore::canView()` só para quem não tem loja; convite de equipe recusa
  e-mail já ligado a outra loja.
- **Sem fila e sem WebSocket** (ver hospedagem).
- **Retenção de dados**: lojas fora do ar têm os dados mantidos por 6 meses (só está escrito nos Termos;
  a exclusão automática ainda não existe).
- O pedido pelo WhatsApp é enviado ao Pixel/GA como **Purchase** (pode ser trocado para Lead se o dono pedir).
- Seeder: em produção o `DatabaseSeeder` roda só o `FaqSeeder` (os usuários de demonstração têm senha `password`).
  Usuários locais: `admin@exibomais.test` e `lojista@exibomais.test` (bancos antigos podem ainda ter `@provador.test`).
- Comandos usam o prefixo `exibomais:` (os antigos `provador:*` ficaram como alias).

## 7. Armadilhas conhecidas

- **`@js(...)` não funciona dentro de atributos de componentes Blade** (`<x-filament::button x-on:click="...@js($x)...">`
  vira texto). Use `{{ \Illuminate\Support\Js::from($x) }}` ou coloque o dado no `x-data` de um elemento HTML comum.
- Área de transferência e push só funcionam em **https** (ou localhost). Em `http://ct.test` o botão "copiar"
  usa um plano B e o push não aparece.
- No Windows, o OpenSSL do PHP pode não achar o `openssl.cnf` (afeta `push:chaves`); em produção (Linux) não.
- Máscaras de formulário no painel usam `x-mask` / `x-mask:dynamic` do Alpine (validade do cartão, número, CEP).
- O Filament 5 usa `string|UnitEnum|null $navigationGroup` e `Schemas\Components\*` (não `Forms\Components\Section` etc.).

## 8. Comandos úteis

```
php artisan test                                   # suíte completa
php artisan servidor:verificar                     # confere cron, e-mail, https, Asaas, push
php artisan exibomais:investigar-loja email@x.com [--asaas]   # relatório de conta/assinatura (só leitura)
php artisan asaas:diagnostico                      # só no sandbox
php artisan push:chaves | push:testar email@x.com
php artisan lojas:resumo-semanal [--loja=slug] [--forcar]
php artisan db:seed --class=FaqSeeder --force
```

## 9. Pendências (em ordem)

1. ~~Rodar `php artisan test` inteiro~~ — feito em 08/12/2026 (153 testes passando). Os testes bloqueiam chamadas HTTP
   reais (`Http::preventStrayRequests()` em `tests/TestCase.php`): todo teste que fala com o Asaas precisa de `Http::fake()`.
2. ~~Assinatura do sócio~~ — investigado em 08/12/2026. A loja `loja-do-gabriel` funcionou (estava no teste, a 1ª cobrança
   é no fim dele). A que falhou foi a `vendevende` (outra conta dele), com IDs do sandbox em produção. Corrigido no código.
3. Conferir em produção: migrations aplicadas até `000036`, chaves VAPID, webhook do Asaas de produção apontando para
   `https://exibomais.com.br/webhooks/asaas`, com o evento `PAYMENT_DELETED` marcado (novo).
4. Adiados pelo dono (não fazer sem pedido): nota fiscal automática pelo Asaas, edição dos dados de cobrança pelo
   lojista, cláusula de reajuste nos Termos, exclusão automática de lojas após 6 meses, taxa de entrega por região.

No momento o foco do dono é **captar clientes**; funcionalidades novas estão em pausa.
