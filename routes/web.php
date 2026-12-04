<?php

use App\Http\Controllers\AsaasWebhookController;
use App\Http\Controllers\PanelManifestController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\TeamInvitationController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use App\Models\Store;
use Illuminate\Support\Facades\Route;

// Site da plataforma (página inicial, termos, privacidade)
Route::get('/', [SiteController::class, 'home'])->name('site.home');
Route::get('/termos', [SiteController::class, 'terms'])->name('site.terms');
Route::get('/privacidade', [SiteController::class, 'privacy'])->name('site.privacy');

// Manifesto do painel ("Adicionar à tela de início"; no iPhone é exigido para o push).
Route::get('/painel.webmanifest', PanelManifestController::class)->name('painel.manifest');

// Convite para a equipe de uma loja (link enviado por e-mail).
Route::get('/convite/{token}', [TeamInvitationController::class, 'show'])->name('team.invite');
Route::post('/convite/{token}', [TeamInvitationController::class, 'accept'])
    ->middleware('throttle:10,1')
    ->name('team.accept');

// Avisos de pagamento do Asaas (sem proteção CSRF; autenticado pelo token do webhook).
Route::post('/webhooks/asaas', AsaasWebhookController::class)
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.asaas');

/*
|--------------------------------------------------------------------------
| Vitrine pública de cada loja: /{slug-da-loja}/...
|--------------------------------------------------------------------------
| O padrão abaixo impede que endereços do sistema (admin, painel, livewire...)
| sejam tratados como lojas.
*/
$reserved = implode('|', array_map('preg_quote', Store::RESERVED_SLUGS));

Route::prefix('{storeSlug}')
    ->where(['storeSlug' => '(?!(?:'.$reserved.')(?![a-z0-9-]))(?!livewire)[a-z0-9][a-z0-9-]*'])
    ->controller(StorefrontController::class)
    ->name('storefront.')
    ->group(function () {
        Route::get('/', 'home')->name('home');
        Route::get('/produtos', 'products')->name('products');
        Route::get('/c/{categorySlug}', 'category')->name('category');
        Route::get('/p/{productSlug}', 'product')->name('product');
        Route::get('/p/{productSlug}/avise-me', 'restock')->name('restock');
        // Eventos anônimos do navegador (favoritos). Sem CSRF: é só contagem, com limite por IP.
        Route::post('/evento', 'event')->name('event')
            ->withoutMiddleware([PreventRequestForgery::class])
            ->middleware('throttle:30,1');
        Route::get('/busca', 'search')->name('search');
        Route::get('/sacola', 'cart')->name('cart');
        Route::get('/favoritos', 'favorites')->name('favorites');
        Route::get('/sobre', 'about')->name('about');
        Route::get('/pedido/{token}', 'order')->name('order');
    });
