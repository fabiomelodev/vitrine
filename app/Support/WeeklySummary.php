<?php

namespace App\Support;

use App\Models\Store;
use App\Notifications\WeeklySummaryNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Resumo semanal por e-mail para o lojista (toda segunda de manhã).
 */
class WeeklySummary
{
    /**
     * Números dos últimos 7 dias comparados com os 7 anteriores.
     *
     * @return array<string, mixed>
     */
    public static function data(Store $store, ?CarbonImmutable $now = null): array
    {
        [$from, $to, $prevFrom, $prevTo] = StoreMetrics::range('7', $now);

        $metrics = new StoreMetrics($store);
        $visits = new VisitMetrics($store);
        $customers = new CustomerMetrics($store);

        $current = $metrics->summary($from, $to);
        $previous = $metrics->summary($prevFrom, $prevTo);
        $visitors = $visits->visitors($from, $to);

        return [
            'from' => $from,
            'to' => $to,
            'visitors' => $visitors,
            'visitors_change' => StoreMetrics::change($visitors, $visits->visitors($prevFrom, $prevTo)),
            'orders' => $current['orders'],
            'orders_change' => StoreMetrics::change($current['orders'], $previous['orders']),
            'sold' => $current['sold'],
            'sold_total' => $current['sold_total'],
            'sold_total_change' => StoreMetrics::change($current['sold_total'], $previous['sold_total']),
            'new_customers' => $customers->summary($from, $to)['new'],
            'top_product' => $metrics->topRequested($from, $to, 1)[0] ?? null,
            'forgotten' => $metrics->forgottenOrders(),
            'lapsed' => $customers->lapsed(0)['count'],
        ];
    }

    /**
     * Envia para uma loja. Devolve true quando o e-mail saiu.
     */
    public static function send(Store $store, bool $force = false): bool
    {
        if (! $store->weekly_summary || ! $store->is_active || ! $store->hasActiveAccess()) {
            return false;
        }

        // Já recebeu nesta semana (o agendador pode rodar mais de uma vez).
        if (! $force && $store->weekly_summary_sent_at?->gt(now()->subDays(6))) {
            return false;
        }

        $emails = $store->orderNotificationEmails();

        if ($emails === []) {
            return false;
        }

        $data = static::data($store);

        // Semana sem nenhum movimento: não manda e-mail vazio.
        if (! $force && $data['visitors'] === 0 && $data['orders'] === 0) {
            return false;
        }

        try {
            Notification::route('mail', $emails)->notifyNow(new WeeklySummaryNotice($store, $data));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        $store->forceFill(['weekly_summary_sent_at' => now()])->saveQuietly();

        return true;
    }

    /**
     * Envia para todas as lojas que querem o resumo. Devolve quantos saíram.
     */
    public static function sendAll(): int
    {
        $sent = 0;

        Store::query()
            ->where('weekly_summary', true)
            ->where('is_active', true)
            ->chunkById(50, function ($stores) use (&$sent) {
                foreach ($stores as $store) {
                    $sent += static::send($store) ? 1 : 0;
                }
            });

        return $sent;
    }
}
