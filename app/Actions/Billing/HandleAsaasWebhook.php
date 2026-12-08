<?php

namespace App\Actions\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Store;
use App\Models\SubscriptionPayment;
use App\Notifications\SubscriptionNotice;
use App\Support\SubscriptionMailer;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Atualiza a loja conforme os eventos do Asaas.
 * https://docs.asaas.com/docs/payment-events
 */
class HandleAsaasWebhook
{
    public const PAID = ['PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED'];

    /** Cobrança no cartão que não passou: recusa na captura ou reprovação na análise de risco. */
    public const CARD_REFUSED = [
        'PAYMENT_CREDIT_CARD_CAPTURE_REFUSED',
        'PAYMENT_REPROVED_BY_RISK_ANALYSIS',
    ];

    /** Pagamento que deixou de valer: estorno, contestação no cartão ou recebimento em dinheiro desfeito. */
    public const REVERSED = [
        'PAYMENT_REFUNDED',
        'PAYMENT_CHARGEBACK_REQUESTED',
        'PAYMENT_CHARGEBACK_DISPUTE',
        'PAYMENT_AWAITING_CHARGEBACK_REVERSAL',
        'PAYMENT_RECEIVED_IN_CASH_UNDONE',
    ];

    public function handle(array $payload): void
    {
        $event = (string) ($payload['event'] ?? '');

        if (isset($payload['payment']) && is_array($payload['payment'])) {
            $this->handlePayment($event, $payload['payment']);

            return;
        }

        if (str_starts_with($event, 'SUBSCRIPTION_') && isset($payload['subscription']['id'])) {
            $this->handleSubscription($event, $payload['subscription']);
        }
    }

    protected function findStore(?string $subscriptionId, ?string $customerId): ?Store
    {
        if ($subscriptionId) {
            $store = Store::query()->where('asaas_subscription_id', $subscriptionId)->first();
            if ($store) {
                return $store;
            }
        }

        return $customerId ? Store::query()->where('asaas_customer_id', $customerId)->first() : null;
    }

    protected function handlePayment(string $event, array $payment): void
    {
        // Cobrança removida no Asaas (ex.: a assinatura dela foi encerrada): some da lista do lojista.
        if ($event === 'PAYMENT_DELETED') {
            if (! empty($payment['id'])) {
                SubscriptionPayment::query()
                    ->where('asaas_payment_id', $payment['id'])
                    ->whereNotIn('status', SubscriptionPayment::PAID_STATUSES)
                    ->delete();
            }

            return;
        }

        $store = $this->findStore($payment['subscription'] ?? null, $payment['customer'] ?? null);

        // Cobrança avulsa ou de outra integração: ignora.
        if (! $store || empty($payment['subscription'])) {
            return;
        }

        SyncSubscriptionPayments::upsert($store, $payment);

        // Cortesia é decisão manual do admin; o Asaas não muda.
        if ($store->subscription_status === SubscriptionStatus::Courtesy) {
            return;
        }

        if (in_array($event, self::PAID, true)) {
            $paidThrough = Carbon::parse($payment['dueDate'] ?? now())->addMonth();
            $wasBlocked = ! $store->hasActiveAccess() || $store->subscription_status === SubscriptionStatus::PastDue;

            $store->forceFill([
                'subscription_status' => SubscriptionStatus::Active,
                'past_due_since' => null,
                'card_refused_at' => null,
                'access_until' => $store->access_until && $store->access_until->gt($paidThrough) ? $store->access_until : $paidThrough,
            ])->save();

            // Cartão manda CONFIRMED e depois RECEIVED: o e-mail sai uma vez por cobrança.
            SubscriptionMailer::send($store, SubscriptionNotice::PAID, 'cobranca:'.$payment['id'], [
                'value' => (float) ($payment['value'] ?? 0),
                'paid_until' => $store->access_until,
                'reactivated' => $wasBlocked,
            ]);

            return;
        }

        if (in_array($event, self::CARD_REFUSED, true)) {
            $this->handleCardRefused($store, $payment);

            return;
        }

        if (in_array($event, self::REVERSED, true)) {
            $this->handleReversal($store);

            return;
        }

        if ($event === 'PAYMENT_OVERDUE') {
            $store->forceFill([
                'subscription_status' => SubscriptionStatus::PastDue,
                'past_due_since' => $store->past_due_since ?? now(),
            ])->save();

            SubscriptionMailer::overdue($store);
        }
    }

    /**
     * Cartão recusado: a cobrança continua em aberto (o status da loja não muda agora),
     * mas o lojista é avisado na hora para trocar o cartão antes do vencimento virar bloqueio.
     */
    protected function handleCardRefused(Store $store, array $payment): void
    {
        $alreadyWarned = $store->card_refused_at !== null;
        $store->forceFill(['card_refused_at' => now()])->save();

        SubscriptionMailer::send($store, SubscriptionNotice::CARD_REFUSED, 'recusa:'.$payment['id'], [
            'value' => (float) ($payment['value'] ?? 0),
            'card' => SetupCardBilling::brandLabel($store->card_brand).($store->card_last_digits ? ' •••• '.$store->card_last_digits : ''),
        ]);

        // Sininho só no primeiro aviso (o Asaas pode tentar e recusar de novo).
        if ($alreadyWarned) {
            return;
        }

        $url = url('painel/'.$store->slug.'/assinatura');

        try {
            $notification = FilamentNotification::make()
                ->title('Cartão recusado')
                ->body('A mensalidade não foi aprovada no cartão. Troque o cartão para sua vitrine não sair do ar.')
                ->icon('heroicon-o-credit-card')
                ->danger()
                ->actions([Action::make('trocar')->label('Trocar cartão')->url($url)])
                ->toDatabase();

            // notifyNow: sem fila (a hospedagem não roda worker).
            foreach ($store->users()->get() as $user) {
                $user->notifyNow($notification);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Recalcula até quando a loja está paga sem o pagamento estornado/contestado.
     * Se não sobrar período pago, a loja entra em atraso (com a tolerância normal).
     */
    protected function handleReversal(Store $store): void
    {
        $paidThrough = $store->paidThrough();
        $stillPaid = $paidThrough && $paidThrough->isFuture();

        if ($store->subscription_status === SubscriptionStatus::Canceled) {
            // Cancelada: fica no ar só até onde ainda está pago.
            $until = now();

            if ($stillPaid) {
                $until = $store->access_until && $store->access_until->lt($paidThrough) ? $store->access_until : $paidThrough;
            }

            $store->forceFill(['access_until' => $until])->save();

            return;
        }

        if ($stillPaid) {
            $store->forceFill(['access_until' => $paidThrough])->save();

            return;
        }

        $store->forceFill([
            'subscription_status' => SubscriptionStatus::PastDue,
            'past_due_since' => $store->past_due_since ?? now(),
            'access_until' => $paidThrough,
        ])->save();

        SubscriptionMailer::overdue($store);
    }

    protected function handleSubscription(string $event, array $subscription): void
    {
        if (! in_array($event, ['SUBSCRIPTION_DELETED', 'SUBSCRIPTION_INACTIVATED'], true)) {
            return;
        }

        $store = Store::query()->where('asaas_subscription_id', $subscription['id'])->first();

        if (! $store || $store->subscription_status === SubscriptionStatus::Courtesy) {
            return;
        }

        $store->forceFill([
            'subscription_status' => SubscriptionStatus::Canceled,
            'asaas_subscription_id' => null,
            'access_until' => $store->access_until ?? now(),
        ])->save();

        SubscriptionMailer::send($store, SubscriptionNotice::CANCELED, 'assinatura:'.$subscription['id'], [
            'until' => $store->access_until,
        ]);
    }
}
