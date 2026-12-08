<?php

namespace App\Actions\Billing;

use App\Models\Store;
use App\Models\SubscriptionPayment;
use App\Services\Asaas\AsaasClient;

/**
 * Antes de assinar, confere se o cliente e a assinatura guardados na loja existem
 * na conta do Asaas em uso. IDs criados nos testes do sandbox (ou removidos no painel
 * do Asaas) não existem na conta de produção e fazem o Asaas recusar a assinatura
 * ("cliente não informado"). Nesse caso, esquece os IDs e cria tudo de novo.
 */
class ForgetMissingAsaasIds
{
    public function __construct(protected AsaasClient $asaas) {}

    public function handle(Store $store): void
    {
        $changes = [];

        if ($store->asaas_subscription_id && $this->asaas->getSubscription($store->asaas_subscription_id) === null) {
            $changes += ['asaas_subscription_id' => null, 'billing_method' => null, 'card_brand' => null, 'card_last_digits' => null];
        }

        if ($store->asaas_customer_id && $this->asaas->getCustomer($store->asaas_customer_id) === null) {
            $changes += ['asaas_customer_id' => null];
        }

        if ($changes !== []) {
            logger()->info('Asaas: IDs antigos esquecidos na loja '.$store->getKey(), array_keys($changes));
            $store->forceFill($changes)->save();
        }

        // Cobranças em aberto da assinatura que não existe: os links não pagam nada nesta conta.
        if (array_key_exists('asaas_subscription_id', $changes)) {
            $store->subscriptionPayments()->whereIn('status', SubscriptionPayment::OPEN_STATUSES)->delete();
        }
    }
}
