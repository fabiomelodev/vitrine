<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Http\Request;

/**
 * Pixel da Meta e Google Analytics 4 da loja (configurados pelo lojista).
 *
 * Os eventos usam um formato único (estilo GA4) e o script da vitrine traduz para os dois:
 *   view_item → ViewContent · add_to_cart → AddToCart · begin_checkout → InitiateCheckout
 *   purchase (pedido enviado) → Purchase · search → Search
 */
class StoreAnalytics
{
    public const PIXEL_PATTERN = '/^\d{10,20}$/';

    public const GA_PATTERN = '/^G-[A-Z0-9]{4,20}$/';

    /** Algum dos dois está configurado (com um ID válido)? */
    public static function enabled(Store $store): bool
    {
        return static::pixelId($store) !== null || static::gaId($store) !== null;
    }

    public static function pixelId(Store $store): ?string
    {
        $id = trim((string) $store->meta_pixel_id);

        return preg_match(self::PIXEL_PATTERN, $id) ? $id : null;
    }

    public static function gaId(Store $store): ?string
    {
        $id = strtoupper(trim((string) $store->ga_measurement_id));

        return preg_match(self::GA_PATTERN, $id) ? $id : null;
    }

    /**
     * Carrega os scripts nesta visita? Não para robôs nem para a equipe da loja
     * olhando a própria vitrine (não suja as métricas nem o público dos anúncios).
     */
    public static function shouldLoad(Store $store, ?Request $request = null): bool
    {
        return static::enabled($store) && ! StorefrontTracker::shouldIgnore($store, $request ?? request());
    }

    /**
     * @return array{id: string, name: string, price: float, quantity: int}
     */
    public static function item(Product $product, int $quantity = 1, ?string $variant = null): array
    {
        return array_filter([
            'id' => (string) $product->getKey(),
            'name' => $product->name,
            'variant' => $variant ?: null,
            'price' => round((float) $product->price, 2),
            'quantity' => max(1, $quantity),
        ], fn ($v) => $v !== null);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public static function payload(array $items, array $extra = []): array
    {
        $value = array_sum(array_map(fn ($i) => ($i['price'] ?? 0) * ($i['quantity'] ?? 1), $items));

        return ['currency' => 'BRL', 'value' => round($value, 2), 'items' => $items] + $extra;
    }

    /** Pedido enviado pelo WhatsApp (o lojista ainda confirma pagamento e entrega). */
    public static function purchase(Order $order): array
    {
        $items = $order->items->map(fn ($item) => array_filter([
            'id' => (string) ($item->product_id ?? $item->product_name),
            'name' => $item->product_name,
            'variant' => $item->variantLabel() ?: null,
            'price' => round((float) $item->unit_price, 2),
            'quantity' => (int) $item->quantity,
        ], fn ($v) => $v !== null))->values()->all();

        return [
            'currency' => 'BRL',
            'value' => round((float) $order->total, 2),
            'transaction_id' => $order->code,
            'coupon' => $order->coupon_code,
            'items' => $items,
        ];
    }
}
