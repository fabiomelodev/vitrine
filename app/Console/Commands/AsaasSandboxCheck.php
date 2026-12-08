<?php

namespace App\Console\Commands;

use App\Actions\Billing\HandleAsaasWebhook;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\AsaasException;
use Illuminate\Console\Command;
use Throwable;

/**
 * Diagnóstico no SANDBOX do Asaas (nunca roda em produção):
 * 1) o cartão automático é aceito com os campos que o sistema envia;
 * 2) cartão recusado volta com mensagem de erro;
 * 3) ao encerrar uma assinatura, a cobrança pendente dela é removida;
 * 4) o webhook tem todos os eventos que o sistema usa.
 * Tudo que é criado (cliente e assinaturas de teste) é apagado no fim.
 */
class AsaasSandboxCheck extends Command
{
    protected $signature = 'asaas:diagnostico';

    protected $description = 'Testa no sandbox do Asaas o cartão automático, a troca de forma de pagamento e os eventos do webhook';

    /** Cartões de teste da documentação do Asaas (aprovação). */
    public const APPROVED_CARDS = ['4444444444444444', '5263837253278275', '4539656048392220'];

    /** Cartão de teste da documentação do Asaas (recusa). */
    public const DECLINED_CARD = '5184019740373151';

    /** Eventos sem os quais a assinatura não funciona direito. */
    public const OPTIONAL_EVENTS = ['SUBSCRIPTION_INACTIVATED', 'PAYMENT_RECEIVED_IN_CASH_UNDONE', 'PAYMENT_AWAITING_CHARGEBACK_REVERSAL', 'PAYMENT_REPROVED_BY_RISK_ANALYSIS'];

    /** @var list<array{0: string, 1: string, 2: string}> */
    protected array $rows = [];

    protected bool $failed = false;

    /** @var list<string> */
    protected array $subscriptions = [];

    public function handle(AsaasClient $asaas): int
    {
        if (! $asaas->isSandbox()) {
            $this->error('Este diagnóstico só roda no sandbox. Confira ASAAS_URL no .env (deve conter "sandbox").');

            return self::FAILURE;
        }

        $this->info('Rodando o diagnóstico no sandbox do Asaas…');

        try {
            $customer = $asaas->createCustomer([
                'name' => 'Diagnóstico '.config('app.name'),
                'cpfCnpj' => '52998224725',
                'email' => 'diagnostico@example.com',
                'mobilePhone' => '11988887777',
                'externalReference' => 'diagnostico',
            ]);
        } catch (Throwable $e) {
            $this->error('Não foi possível criar o cliente de teste: '.$e->getMessage());

            return self::FAILURE;
        }

        try {
            $this->checkApprovedCard($asaas, $customer['id']);
            $this->checkDeclinedCard($asaas, $customer['id']);
            $this->checkSwitchRemovesPendingCharge($asaas, $customer['id']);
        } finally {
            foreach ($this->subscriptions as $id) {
                try {
                    $asaas->cancelSubscription($id);
                } catch (Throwable) {
                    // Já removida.
                }
            }

            try {
                $asaas->deleteCustomer($customer['id']);
            } catch (Throwable) {
                // Sem problema: é só o cliente de teste.
            }
        }

        $this->checkWebhookEvents($asaas);

        $this->newLine();
        $this->table(['Verificação', 'Resultado', 'Detalhes'], $this->rows);

        if ($this->failed) {
            $this->warn('Há itens com problema. Mande esta tabela para ajustarmos.');

            return self::FAILURE;
        }

        $this->info('Tudo certo. O cliente e as assinaturas de teste foram apagados.');

        return self::SUCCESS;
    }

    protected function cardPayload(string $customerId, string $number, string $dueDate): array
    {
        return [
            'customer' => $customerId,
            'value' => 10,
            'nextDueDate' => $dueDate,
            'cycle' => 'MONTHLY',
            'description' => 'Diagnóstico '.config('app.name'),
            'externalReference' => 'diagnostico',
            'creditCard' => [
                'holderName' => 'TITULAR TESTE',
                'number' => $number,
                'expiryMonth' => '12',
                'expiryYear' => (string) (now()->year + 3),
                'ccv' => '123',
            ],
            'creditCardHolderInfo' => [
                'name' => 'Titular Teste',
                'email' => 'diagnostico@example.com',
                'cpfCnpj' => '52998224725',
                'postalCode' => '01310100',
                'addressNumber' => '100',
                'phone' => '11988887777',
                'mobilePhone' => '11988887777',
            ],
            'remoteIp' => '200.150.100.50',
        ];
    }

    protected function checkApprovedCard(AsaasClient $asaas, string $customerId): void
    {
        $errors = [];

        foreach (self::APPROVED_CARDS as $number) {
            try {
                $subscription = $asaas->createCardSubscription($this->cardPayload($customerId, $number, now()->addMonth()->toDateString()));
                $this->subscriptions[] = $subscription['id'];

                $card = $subscription['creditCard'] ?? null;
                $detail = 'Aceito com o cartão final '.substr($number, -4).'. '
                    .($card
                        ? 'O Asaas devolveu bandeira '.($card['creditCardBrand'] ?? '?').' e final '.($card['creditCardNumber'] ?? '?').'.'
                        : 'O Asaas não devolveu os dados do cartão; o painel usa a bandeira detectada pelo número.');

                $this->ok('1. Cartão automático (campos do titular)', $detail);

                return;
            } catch (Throwable $e) {
                $errors[] = substr($number, -4).': '.$e->getMessage();
            }
        }

        $this->failRow('1. Cartão automático (campos do titular)', 'Recusado com todos os cartões de teste. '.implode(' | ', $errors));
    }

    protected function checkDeclinedCard(AsaasClient $asaas, string $customerId): void
    {
        try {
            $subscription = $asaas->createCardSubscription($this->cardPayload($customerId, self::DECLINED_CARD, now()->toDateString()));
            $this->subscriptions[] = $subscription['id'];

            $this->warnRow('2. Cartão recusado', 'O sandbox aceitou o cartão de recusa ao criar a assinatura. Nesse caso a recusa aparece só na cobrança (vira "Vencida").');
        } catch (AsaasException $e) {
            $this->ok('2. Cartão recusado', 'O lojista vê a mensagem do Asaas: "'.$e->getMessage().'"');
        } catch (Throwable $e) {
            $this->failRow('2. Cartão recusado', 'Erro inesperado: '.$e->getMessage());
        }
    }

    protected function checkSwitchRemovesPendingCharge(AsaasClient $asaas, string $customerId): void
    {
        $label = '3. Troca Pix/boleto → cartão';

        try {
            $subscription = $this->step('criar assinatura Pix/boleto', fn () => $asaas->createSubscription([
                'customer' => $customerId,
                'billingType' => 'UNDEFINED',
                'value' => 10,
                'nextDueDate' => now()->toDateString(),
                'cycle' => 'MONTHLY',
                'description' => 'Diagnóstico '.config('app.name'),
                'externalReference' => 'diagnostico',
            ]));
            $this->subscriptions[] = $subscription['id'];

            // O Asaas pode levar alguns segundos para gerar a 1ª cobrança.
            $payment = null;
            foreach ([0, 2, 4] as $wait) {
                $this->pause($wait);
                $payment = collect($this->step('listar cobranças da assinatura', fn () => $asaas->subscriptionPayments($subscription['id'])))->first();

                if ($payment) {
                    break;
                }
            }

            if (! $payment) {
                $this->warnRow($label, 'O Asaas não gerou a cobrança a tempo; rode o diagnóstico de novo.');

                return;
            }

            $this->step('encerrar a assinatura', fn () => $asaas->cancelSubscription($subscription['id']));
            $after = $this->step('consultar a cobrança depois de encerrar', fn () => $asaas->getPayment($payment['id']));

            if ($after === null || ($after['deleted'] ?? false)) {
                $this->ok($label, 'Ao encerrar a assinatura antiga, a cobrança pendente dela foi removida. Não há cobrança em dobro.');
            } else {
                $this->failRow($label, 'A cobrança pendente continuou existindo (status '.($after['status'] ?? '?').'). Precisamos removê-la na troca.');
            }
        } catch (Throwable $e) {
            $this->failRow($label, $e->getMessage());
        }
    }

    /**
     * Roda uma etapa e tenta de novo uma vez (o sandbox às vezes responde "erro desconhecido").
     * Em caso de falha, a mensagem diz qual etapa deu erro.
     */
    protected function step(string $name, callable $action): mixed
    {
        try {
            return $action();
        } catch (Throwable $first) {
            $this->pause(3);

            try {
                return $action();
            } catch (Throwable $second) {
                throw new AsaasException('Falhou ao '.$name.' (2 tentativas): '.$second->getMessage(), 0, $second);
            }
        }
    }

    protected function pause(int $seconds): void
    {
        if ($seconds > 0 && ! app()->runningUnitTests()) {
            sleep($seconds);
        }
    }

    protected function checkWebhookEvents(AsaasClient $asaas): void
    {
        $label = '4. Eventos do webhook';
        $required = [
            ...HandleAsaasWebhook::PAID,
            'PAYMENT_OVERDUE',
            'PAYMENT_DELETED',
            ...HandleAsaasWebhook::REVERSED,
            ...HandleAsaasWebhook::CARD_REFUSED,
            'SUBSCRIPTION_DELETED',
            'SUBSCRIPTION_INACTIVATED',
        ];

        try {
            $webhooks = collect($asaas->webhooks())
                ->filter(fn (array $w) => str_contains((string) ($w['url'] ?? ''), '/webhooks/asaas'));
        } catch (Throwable $e) {
            $this->warnRow($label, 'Não consegui ler a configuração ('.$e->getMessage().'). Confira no painel do Asaas se estes eventos estão marcados: '.implode(', ', $required));

            return;
        }

        if ($webhooks->isEmpty()) {
            $this->failRow($label, 'Nenhum webhook apontando para /webhooks/asaas. Cadastre em Integrações → Webhooks.');

            return;
        }

        $webhook = $webhooks->first();
        $events = $webhooks->pluck('events')->flatten()->unique()->all();
        $missing = array_values(array_diff($required, $events));
        $missingRequired = array_values(array_diff($missing, self::OPTIONAL_EVENTS));

        $problems = [];

        if (($webhook['enabled'] ?? true) === false) {
            $problems[] = 'o webhook está desativado';
        }

        if (($webhook['interrupted'] ?? false) === true) {
            $problems[] = 'a fila de envios está pausada por erros (reative no painel do Asaas)';
        }

        if ($missingRequired !== []) {
            $problems[] = 'faltam os eventos '.implode(', ', $missingRequired);
        }

        if ($problems !== []) {
            $this->failRow($label, ucfirst(implode('; ', $problems)).'.');

            return;
        }

        $this->ok($label, 'URL '.$webhook['url'].' com todos os eventos necessários.'
            .($missing !== [] ? ' Opcionais não marcados: '.implode(', ', $missing).'.' : ''));
    }

    protected function ok(string $label, string $detail): void
    {
        $this->rows[] = [$label, '✓ OK', $detail];
    }

    protected function warnRow(string $label, string $detail): void
    {
        $this->rows[] = [$label, '! Atenção', $detail];
    }

    protected function failRow(string $label, string $detail): void
    {
        $this->failed = true;
        $this->rows[] = [$label, '✗ Problema', $detail];
    }
}
