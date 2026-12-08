<?php

namespace App\Actions\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Store;
use App\Models\SubscriptionPayment;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\AsaasException;
use App\Support\Document;

/**
 * Cria (ou reaproveita) o cliente no Asaas e a assinatura mensal da loja.
 * Retorna o link da 1ª cobrança, onde o lojista escolhe Pix, boleto ou cartão.
 */
class StartSubscription
{
    public function __construct(
        protected AsaasClient $asaas,
        protected SyncSubscriptionPayments $syncPayments,
        protected ForgetMissingAsaasIds $forgetMissing,
    ) {}

    /**
     * @param  array{billing_name: string, billing_document: string, billing_email: string, billing_phone: ?string}  $billing
     */
    public function handle(Store $store, array $billing): ?string
    {
        $plan = $store->plan;

        if (! $plan) {
            throw new AsaasException('A loja não tem plano definido. Fale com o suporte.');
        }

        // Cliente/assinatura de testes (sandbox) ou removidos no Asaas: começa do zero.
        $this->forgetMissing->handle($store);
        $store->refresh();

        if ($store->hasSubscription()) {
            return $store->subscriptionPayments()->whereNotIn('status', SubscriptionPayment::PAID_STATUSES)->value('invoice_url');
        }

        $store->fill($billing)->save();

        if (! $store->asaas_customer_id) {
            $customer = $this->asaas->createCustomer(array_filter([
                'name' => $billing['billing_name'],
                'cpfCnpj' => Document::digits($billing['billing_document']),
                'email' => $billing['billing_email'],
                'mobilePhone' => preg_replace('/\D/', '', (string) ($billing['billing_phone'] ?? '')) ?: null,
                'externalReference' => 'store:'.$store->getKey(),
            ]));

            $store->forceFill(['asaas_customer_id' => $customer['id']])->save();
        }

        $inTrial = $store->hasTrialLeft();

        // Cancelou e voltou antes de acabar o período já pago: não cobra de novo esses dias.
        $paidUntil = ! $inTrial && $store->subscription_status === SubscriptionStatus::Canceled && $store->access_until?->isFuture()
            ? $store->access_until->copy()
            : null;

        // 1º vencimento: no fim do teste, no fim do período já pago, ou hoje.
        $firstDue = match (true) {
            $inTrial => $store->trial_ends_at->copy()->startOfDay(),
            $paidUntil !== null => $paidUntil->copy()->startOfDay(),
            default => now()->startOfDay(),
        };

        $subscription = $this->asaas->createSubscription([
            'customer' => $store->asaas_customer_id,
            'billingType' => 'UNDEFINED',
            'value' => (float) $plan->price,
            'nextDueDate' => $firstDue->toDateString(),
            'cycle' => 'MONTHLY',
            'description' => 'Assinatura '.config('app.name').' — '.$store->name,
            'externalReference' => 'store:'.$store->getKey(),
        ]);

        $store->forceFill(['billing_method' => SetupCardBilling::METHOD_INVOICE, 'card_brand' => null, 'card_last_digits' => null]);

        $store->forceFill($paidUntil !== null
            // Continua ativa até o fim do que já pagou; depois vale a regra normal de atraso.
            ? [
                'asaas_subscription_id' => $subscription['id'],
                'subscription_status' => SubscriptionStatus::Active,
                'access_until' => $paidUntil,
                'past_due_since' => null,
            ]
            // Até o 1º pagamento compensar, a loja fica "em teste" com a tolerância de Store::GRACE_DAYS.
            : [
                'asaas_subscription_id' => $subscription['id'],
                'subscription_status' => SubscriptionStatus::Trialing,
                'trial_ends_at' => $inTrial ? $store->trial_ends_at : now(),
                'access_until' => null,
                'past_due_since' => null,
            ])->save();

        $payments = $this->syncPayments->handle($store);

        return collect($payments)->first()?->invoice_url;
    }
}
