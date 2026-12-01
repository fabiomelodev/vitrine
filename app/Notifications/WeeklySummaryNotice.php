<?php

namespace App\Notifications;

use App\Models\Store;
use App\Support\Format;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Resumo da semana para o lojista. Enviado na hora (sem fila).
 */
class WeeklySummaryNotice extends Notification
{
    /**
     * @param  array<string, mixed>  $data  ver App\Support\WeeklySummary::data()
     */
    public function __construct(public Store $store, public array $data) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = $this->data;
        $store = $this->store;
        $painel = url('painel/'.$store->slug);
        $int = fn ($n) => number_format((float) $n, 0, ',', '.');
        $change = fn (?int $c) => $c === null ? '' : ' ('.($c >= 0 ? '↑ ' : '↓ ').abs($c).'% vs semana anterior)';

        $mail = (new MailMessage)
            ->subject("Sua semana na vitrine — {$store->name}")
            ->greeting('Resumo da semana')
            ->line("Como foi a **{$store->name}** de {$d['from']->format('d/m')} a {$d['to']->format('d/m')}:")
            ->line('**Visitantes:** '.$int($d['visitors']).$change($d['visitors_change']))
            ->line('**Pedidos recebidos:** '.$int($d['orders']).$change($d['orders_change']))
            ->line('**Vendido:** '.Format::money($d['sold_total']).' em '.$int($d['sold']).' '.($d['sold'] === 1 ? 'pedido' : 'pedidos').$change($d['sold_total_change']))
            ->line('**Clientes novas:** '.$int($d['new_customers']));

        if ($d['top_product']) {
            $p = $d['top_product'];
            $mail->line("**Mais pedido:** {$p['name']} ({$p['pieces']} ".($p['pieces'] === 1 ? 'peça' : 'peças').')');
        }

        if ($d['forgotten'] > 0) {
            $mail->line("⚠️ **{$d['forgotten']} ".($d['forgotten'] === 1 ? 'pedido está' : 'pedidos estão').' em aberto há mais de '.\App\Support\StoreMetrics::FORGOTTEN_AFTER_DAYS.' dias.** Marque como Vendido ou Cancelado para os números ficarem certos.');
        }

        if ($d['lapsed'] > 0) {
            $mail->line("💬 **{$d['lapsed']} ".($d['lapsed'] === 1 ? 'cliente que já comprou sumiu' : 'clientes que já compraram sumiram').'.** Na aba Clientes das Métricas tem um botão para chamar cada uma no WhatsApp com mensagem pronta.');
        }

        return $mail
            ->action('Ver as métricas', $painel.'/metricas')
            ->line('Não quer mais receber? Desligue em Configurações da loja › Pedidos.');
    }
}
