<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Store;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Métricas de clientes do lojista, a partir dos pedidos.
 *
 * Cada cliente é identificado pelo WhatsApp informado no pedido.
 */
class CustomerMetrics
{
    /** Cliente "sumida": comprou e não faz pedido há pelo menos isso. */
    public const LAPSED_AFTER_DAYS = 60;

    /** Depois disso, a cliente sai da lista de sumidas (contato frio demais). */
    public const LAPSED_UNTIL_DAYS = 365;

    /** @var Collection<int, Order>|null */
    protected ?Collection $orders = null;

    public function __construct(public readonly Store $store) {}

    /**
     * Clientes do período: novas (primeiro pedido no período) e que voltaram (já tinham pedido antes).
     *
     * @return array{customers: int, new: int, returning: int, repeat_rate: ?float}
     */
    public function summary(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $customers = 0;
        $new = 0;
        $everyone = 0;
        $repeat = 0;

        foreach ($this->customers() as $c) {
            $upToEnd = $c['orders']->filter(fn (Order $o) => $o->created_at->lte($to));

            if ($upToEnd->isEmpty()) {
                continue;
            }

            $everyone++;
            $repeat += $upToEnd->count() >= 2 ? 1 : 0;

            if ($upToEnd->contains(fn (Order $o) => $o->created_at->gte($from))) {
                $customers++;
                $new += $upToEnd->min('created_at')->gte($from) ? 1 : 0;
            }
        }

        return [
            'customers' => $customers,
            'new' => $new,
            'returning' => $customers - $new,
            // De todas as clientes até o fim do período, quantas fizeram 2 pedidos ou mais.
            'repeat_rate' => $everyone > 0 ? round($repeat / $everyone * 100, 1) : null,
        ];
    }

    /**
     * Quem mais comprou no período (valor vendido; empate pelo número de pedidos).
     *
     * @return list<array{name: string, phone: string, orders: int, sold: int, sold_total: float, last_order: Carbon, whatsapp_url: string}>
     */
    public function topCustomers(CarbonImmutable $from, CarbonImmutable $to, int $limit = 10): array
    {
        return $this->customers()
            ->map(function (array $c) use ($from, $to) {
                $inPeriod = $c['orders']->filter(fn (Order $o) => $o->created_at->between($from, $to));
                $sold = $inPeriod->filter(fn (Order $o) => $o->status === OrderStatus::Confirmed);

                return $this->row($c) + [
                    'orders' => $inPeriod->count(),
                    'sold' => $sold->count(),
                    'sold_total' => round((float) $sold->sum('total'), 2),
                ];
            })
            ->filter(fn (array $r) => $r['orders'] > 0)
            ->sortBy([['sold_total', 'desc'], ['orders', 'desc']])
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * Clientes que já compraram e sumiram: último pedido entre 60 e 365 dias atrás.
     * As que mais compraram aparecem primeiro, com mensagem pronta para o WhatsApp.
     *
     * @return array{count: int, items: list<array{name: string, phone: string, sold: int, sold_total: float, last_order: Carbon, days: int, whatsapp_url: string}>}
     */
    public function lapsed(int $limit = 20): array
    {
        $now = now();
        $after = $now->copy()->subDays(self::LAPSED_AFTER_DAYS);
        $until = $now->copy()->subDays(self::LAPSED_UNTIL_DAYS);

        $rows = $this->customers()
            ->map(function (array $c) {
                $sold = $c['orders']->filter(fn (Order $o) => $o->status === OrderStatus::Confirmed);

                return $this->row($c) + [
                    'sold' => $sold->count(),
                    'sold_total' => round((float) $sold->sum('total'), 2),
                ];
            })
            ->filter(fn (array $r) => $r['sold'] > 0 && $r['last_order']->lt($after) && $r['last_order']->gte($until))
            ->sortBy([['sold_total', 'desc'], ['last_order', 'desc']])
            ->values();

        return [
            'count' => $rows->count(),
            'items' => $rows->take($limit)->map(function (array $r) use ($now) {
                $r['days'] = (int) $r['last_order']->diffInDays($now);
                $r['whatsapp_url'] = $r['whatsapp_url'].'?text='.rawurlencode($this->comeBackMessage($r['name']));

                return $r;
            })->all(),
        ];
    }

    /**
     * Mensagem para chamar a cliente de volta.
     */
    public function comeBackMessage(string $name): string
    {
        $first = Str::of($name)->trim()->before(' ')->title()->toString();

        return trim(sprintf(
            "Oi%s! Tudo bem? Aqui é da %s. Chegaram novidades que têm a sua cara, separei o link para você dar uma olhada: %s",
            $first !== '' ? ', '.$first : '',
            $this->store->name,
            $this->store->publicUrl()
        ));
    }

    /**
     * Mesmo número com ou sem o 55 do Brasil vira a mesma cliente.
     */
    public static function phoneKey(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return str_starts_with($digits, '55') && strlen($digits) > 11 ? substr($digits, 2) : $digits;
    }

    /**
     * @return Collection<string, array{orders: Collection<int, Order>}>
     */
    protected function customers(): Collection
    {
        $this->orders ??= Order::query()
            ->where('store_id', $this->store->getKey())
            ->where('customer_phone', '!=', '')
            ->orderBy('created_at')
            ->get(['id', 'customer_name', 'customer_phone', 'status', 'total', 'created_at']);

        return $this->orders
            ->groupBy(fn (Order $o) => static::phoneKey($o->customer_phone))
            ->filter(fn ($orders, $key) => $key !== '')
            ->map(fn (Collection $orders) => ['orders' => $orders->values()]);
    }

    /**
     * @param  array{orders: Collection<int, Order>}  $c
     * @return array{name: string, phone: string, last_order: Carbon, whatsapp_url: string}
     */
    protected function row(array $c): array
    {
        /** @var Order $last */
        $last = $c['orders']->last();

        return [
            'name' => (string) $last->customer_name,
            'phone' => $last->formattedPhone(),
            'last_order' => $last->created_at,
            'whatsapp_url' => $last->customerWhatsappUrl(),
        ];
    }
}
