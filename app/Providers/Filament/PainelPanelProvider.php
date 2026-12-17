<?php

namespace App\Providers\Filament;

use App\Filament\Painel\Pages\Auth\Register;
use App\Filament\Painel\Pages\Tenancy\EditStoreProfile;
use App\Filament\Painel\Pages\Tenancy\RegisterStore;
use App\Http\Middleware\EnsureStoreHasSubscription;
use App\Http\Middleware\EnsureStoreIsActive;
use App\Http\Middleware\TrackSiteVisit;
use App\Livewire\Painel\NewOrderAlert;
use App\Models\Store;
use App\Support\Platform;
use App\Support\PlatformAnalytics;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Painel do lojista: cada usuário gerencia a(s) sua(s) loja(s).
 * URL: /painel/{slug-da-loja}/...
 */
class PainelPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('painel')
            ->path('painel')
            ->login()
            ->registration(Register::class)
            ->passwordReset()
            ->profile()
            // Logo enviada em Configurações; sem logo, o Filament mostra o nome (APP_NAME).
            ->brandName(fn (): string => Platform::name())
            ->brandLogo(fn (): ?string => Platform::logoUrl())
            ->brandLogoHeight('2.25rem')
            ->colors([
                'primary' => Color::Stone,
            ])
            // Ordem dos grupos do menu lateral (o Painel de controle fica no topo, sem grupo).
            ->navigationGroups(['Análise', 'Produtos e Mídias', 'Gestão', 'Outros'])
            ->tenant(Store::class, slugAttribute: 'slug')
            ->tenantRegistration(RegisterStore::class)
            ->tenantProfile(EditStoreProfile::class)
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->tenantMiddleware([
                EnsureStoreIsActive::class,
            ], isPersistent: true)
            ->tenantMiddleware([
                EnsureStoreHasSubscription::class,
            ])
            ->renderHook(
                PanelsRenderHook::CONTENT_START,
                fn () => view('filament.painel.subscription-banner'),
            )
            // Pixel/Analytics da plataforma: só no cadastro/entrada, em "Criar minha loja", na Assinatura
            // e na primeira página depois de uma conversão (loja criada).
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => PlatformAnalytics::shouldLoad() && (
                    request()->routeIs('filament.painel.auth.*', 'filament.painel.tenant.registration', '*assinatura*')
                    || PlatformAnalytics::hasPending()
                )
                    ? Blade::render('<x-analytics-tags :pixel="$pixel" :ga="$ga" :events="$events" />', [
                        'pixel' => PlatformAnalytics::pixelId(),
                        'ga' => PlatformAnalytics::gaId(),
                        'events' => PlatformAnalytics::pull(),
                    ])
                    : '',
            )
            // Manifesto: permite instalar o painel no celular (no iPhone, exigido para o push).
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => '<link rel="manifest" href="'.e(url('painel.webmanifest')).'">'
                    .'<meta name="apple-mobile-web-app-capable" content="yes">'
                    .'<meta name="apple-mobile-web-app-title" content="'.e(Platform::name()).'">'
                    .(($logo = Platform::logoUrl()) ? '<link rel="apple-touch-icon" href="'.e($logo).'">' : ''),
            )
            // Som e aviso na tela quando chega pedido novo (botão de ligar/desligar ao lado do usuário).
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn (): string => Blade::render('@livewire(\\'.NewOrderAlert::class.'::class)'),
            )
            ->renderHook(
                PanelsRenderHook::TENANT_MENU_AFTER,
                fn () => view('filament.painel.storefront-button'),
            )
            ->discoverResources(in: app_path('Filament/Painel/Resources'), for: 'App\Filament\Painel\Resources')
            ->discoverPages(in: app_path('Filament/Painel/Pages'), for: 'App\Filament\Painel\Pages')
            ->discoverWidgets(in: app_path('Filament/Painel/Widgets'), for: 'App\Filament\Painel\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                // Conta a visita à página de cadastro e guarda a origem (as rotas do painel não passam pelo grupo "web").
                TrackSiteVisit::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
