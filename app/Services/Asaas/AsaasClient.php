<?php

namespace App\Services\Asaas;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente mínimo da API v3 do Asaas.
 * Documentação: https://docs.asaas.com
 */
class AsaasClient
{
    protected function http(int $timeout = 20): PendingRequest
    {
        $key = config('services.asaas.key');

        if (blank($key)) {
            throw new AsaasException('A chave do Asaas (ASAAS_API_KEY) não está configurada.');
        }

        return Http::baseUrl(rtrim((string) config('services.asaas.url'), '/'))
            ->withHeaders([
                'access_token' => $key,
                'User-Agent' => preg_replace('/[^A-Za-z0-9]/', '', (string) config('app.name')).'/1.0',
            ])
            ->acceptJson()
            ->asJson()
            ->timeout($timeout);
    }

    protected function check(Response $response): array
    {
        if ($response->failed()) {
            $errors = collect($response->json('errors') ?? []);
            $message = $errors->pluck('description')->filter()->unique()->implode(' ')
                ?: 'Erro ao falar com o Asaas (HTTP '.$response->status().').';

            // Registra o código do erro (sem dados do cartão) para descobrir a causa depois.
            logger()->warning('Asaas recusou a requisição', [
                'status' => $response->status(),
                'codes' => $errors->pluck('code')->all(),
                'message' => $message,
            ]);

            throw new AsaasException($message);
        }

        return $response->json() ?? [];
    }

    /**
     * @param  array{name: string, cpfCnpj: string, email?: string, mobilePhone?: string, externalReference?: string}  $data
     */
    public function createCustomer(array $data): array
    {
        return $this->check($this->http()->post('/customers', $data));
    }

    /**
     * @param  array{customer: string, billingType: string, value: float, nextDueDate: string, cycle: string, description?: string, externalReference?: string}  $data
     */
    public function createSubscription(array $data): array
    {
        return $this->check($this->http()->post('/subscriptions', $data));
    }

    /**
     * Assinatura cobrada automaticamente no cartão. O Asaas recomenda esperar até 60s
     * e não repetir a chamada sem conferir, para não criar assinatura duplicada.
     *
     * @param  array<string, mixed>  $data  inclui creditCard, creditCardHolderInfo e remoteIp
     */
    public function createCardSubscription(array $data): array
    {
        return $this->check($this->http(60)->post('/subscriptions', [...$data, 'billingType' => 'CREDIT_CARD']));
    }

    /**
     * Troca o cartão da assinatura, sem cobrar na hora.
     *
     * @param  array<string, mixed>  $data  creditCard, creditCardHolderInfo e remoteIp
     */
    public function updateSubscriptionCard(string $subscriptionId, array $data): array
    {
        return $this->check($this->http(60)->post("/subscriptions/{$subscriptionId}/updateCreditCard", $data));
    }

    public function subscriptionPayments(string $subscriptionId): array
    {
        return $this->check($this->http()->get("/subscriptions/{$subscriptionId}/payments"))['data'] ?? [];
    }

    public function createPayment(array $data): array
    {
        return $this->check($this->http()->post('/payments', $data));
    }

    /**
     * Uma cobrança. Retorna null quando o Asaas não a encontra (ex.: removida).
     */
    public function getPayment(string $paymentId): ?array
    {
        $response = $this->http()->get("/payments/{$paymentId}");

        return $response->status() === 404 ? null : $this->check($response);
    }

    /**
     * Cliente no Asaas. Null quando não existe nesta conta (ex.: criado no sandbox) ou foi removido.
     */
    public function getCustomer(string $customerId): ?array
    {
        $response = $this->http()->get("/customers/{$customerId}");

        if ($response->status() === 404) {
            return null;
        }

        $customer = $this->check($response);

        return ($customer['deleted'] ?? false) ? null : $customer;
    }

    /**
     * Assinatura no Asaas. Null quando não existe nesta conta ou foi removida.
     */
    public function getSubscription(string $subscriptionId): ?array
    {
        $response = $this->http()->get("/subscriptions/{$subscriptionId}");

        if ($response->status() === 404) {
            return null;
        }

        $subscription = $this->check($response);

        return ($subscription['deleted'] ?? false) || ($subscription['status'] ?? null) === 'INACTIVE' ? null : $subscription;
    }

    public function deleteCustomer(string $customerId): array
    {
        return $this->check($this->http()->delete("/customers/{$customerId}"));
    }

    /**
     * Webhooks configurados na conta (API de múltiplos webhooks).
     */
    public function webhooks(): array
    {
        return $this->check($this->http()->get('/webhooks'))['data'] ?? [];
    }

    /**
     * Para o diagnóstico do sandbox: informa se a conta conectada é de testes.
     */
    public function isSandbox(): bool
    {
        return str_contains((string) config('services.asaas.url'), 'sandbox');
    }

    /**
     * Encerra a assinatura. Null quando ela já não existe nesta conta (ex.: criada no sandbox).
     */
    public function cancelSubscription(string $subscriptionId): ?array
    {
        $response = $this->http()->delete("/subscriptions/{$subscriptionId}");

        if ($response->status() === 404) {
            return null;
        }

        return $this->check($response);
    }
}
