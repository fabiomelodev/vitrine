<?php

namespace App\Support;

use App\Models\AcquisitionChannel;
use App\Models\SiteVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Throwable;

/**
 * "De onde vêm os lojistas": origem das visitas ao site da plataforma e das contas novas.
 *
 * A origem vem do link (?utm_source=instagram; ?origem=instagram também vale) ou, sem parâmetro, do site anterior
 * ou do navegador do app (o do Instagram se identifica). Ela fica num cookie por 60 dias e vai para
 * a conta quando a pessoa se cadastra. Usa os mesmos nomes de origem das métricas da vitrine.
 */
class SiteAcquisition
{
    public const COOKIE = 'exibo_origem';

    /** 60 dias, em minutos. */
    public const COOKIE_MINUTES = 60 * 24 * 60;

    /** Páginas do site que contam como visita (o cadastro também: o link pode levar direto para ele). */
    public const TRACKED_ROUTES = ['site.*', 'filament.painel.auth.register'];

    public static function handle(Request $request): void
    {
        if (! $request->isMethod('GET') || ! $request->routeIs(...self::TRACKED_ROUTES) || static::shouldIgnore($request)) {
            return;
        }

        $remembered = static::rememberedSource($request);
        $detected = StorefrontTracker::detectSource($request);
        $fromLink = $request->filled('origem') || $request->filled('utm_source');

        // Primeira origem conhecida; um link com origem sempre vale, e "direto" cede para uma origem de verdade.
        if ($detected !== null && ($fromLink || $remembered === null || ($remembered === 'direto' && $detected !== 'direto'))) {
            Cookie::queue(Cookie::make(self::COOKIE, $detected, self::COOKIE_MINUTES, '/', null, null, true, false, 'lax'));
            $remembered = $detected;
        }

        try {
            SiteVisit::query()->insertOrIgnore([
                'date' => now()->toDateString(),
                'visitor' => StorefrontTracker::visitor($request),
                'source' => $detected ?? $remembered ?? 'direto',
                'landing' => Str::limit('/'.ltrim($request->path(), '/'), 117, '…'),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Origem guardada para a conta que está sendo criada agora. */
    public static function signupSource(?Request $request = null): string
    {
        return static::rememberedSource($request ?? request()) ?? 'direto';
    }

    public static function rememberedSource(Request $request): ?string
    {
        $value = $request->cookie(self::COOKIE);

        return is_string($value) && $value !== '' ? StorefrontTracker::normalizeSource($value) : null;
    }

    /**
     * Nome do canal cadastrado no admin (ex.: "Panfleto da feira") ou o nome padrão da origem
     * ("Instagram", "Direto ou sem origem"). Contas antigas (antes do rastreio) ficam sem origem.
     */
    public static function label(?string $source): string
    {
        if ($source === null) {
            return 'Antes do rastreio';
        }

        return AcquisitionChannel::names()[$source] ?? StorefrontTracker::sourceLabel($source);
    }

    public static function shareUrl(string $source): string
    {
        return rtrim((string) config('app.url'), '/').'/?utm_source='.$source;
    }

    /** Robôs e quem já está logado (lojistas, admin) não contam como visita. */
    protected static function shouldIgnore(Request $request): bool
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return true;
        }

        return StorefrontTracker::isBot($request) || $request->user() !== null;
    }
}
