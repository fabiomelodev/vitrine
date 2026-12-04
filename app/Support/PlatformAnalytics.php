<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\Store;
use Illuminate\Http\Request;

/**
 * Pixel da Meta e Google Analytics da PLATAFORMA (configurados no admin), para medir
 * os anúncios que trazem lojistas. Separados dos Pixels de cada loja, que só rodam nas vitrines.
 *
 * Onde carregam: site (página inicial, termos, privacidade), telas de entrar/cadastro do painel,
 * página de Assinatura e a primeira página depois de criar a loja (para registrar a conversão).
 */
class PlatformAnalytics
{
    protected const SESSION_KEY = 'platform_track';

    public static function pixelId(): ?string
    {
        $id = trim((string) Setting::get('platform_meta_pixel_id'));

        return preg_match(StoreAnalytics::PIXEL_PATTERN, $id) ? $id : null;
    }

    public static function gaId(): ?string
    {
        $id = strtoupper(trim((string) Setting::get('platform_ga_id')));

        return preg_match(StoreAnalytics::GA_PATTERN, $id) ? $id : null;
    }

    public static function enabled(): bool
    {
        return static::pixelId() !== null || static::gaId() !== null;
    }

    /** Não mede o próprio admin navegando. */
    public static function shouldLoad(?Request $request = null): bool
    {
        return static::enabled() && ! ($request ?? request())->user()?->is_super_admin;
    }

    /**
     * Guarda um evento para ser enviado na próxima página carregada (ex.: depois de criar a loja).
     *
     * @param  array<string, mixed>  $params
     */
    public static function queue(string $event, array $params = []): void
    {
        if (static::enabled()) {
            session()->push(self::SESSION_KEY, [$event, $params]);
        }
    }

    public static function hasPending(): bool
    {
        return session()->has(self::SESSION_KEY);
    }

    /**
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    public static function pull(): array
    {
        return (array) session()->pull(self::SESSION_KEY, []);
    }

    /** Dados da assinatura para o evento "Subscribe" (Meta) / "purchase" (GA4). */
    public static function subscription(Store $store): array
    {
        $price = (float) ($store->plan?->price ?? 0);

        return [
            'currency' => 'BRL',
            'value' => round($price, 2),
            'transaction_id' => 'assinatura-'.$store->getKey(),
            'items' => [[
                'id' => 'plano-'.($store->plan?->getKey() ?? 'padrao'),
                'name' => $store->plan?->name ?? 'Assinatura',
                'price' => round($price, 2),
                'quantity' => 1,
            ]],
        ];
    }
}
