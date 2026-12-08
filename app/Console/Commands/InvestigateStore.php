<?php

namespace App\Console\Commands;

use App\Models\Store;
use App\Models\User;
use App\Services\Asaas\AsaasClient;
use App\Support\Document;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Relatório de uma conta para investigar problemas de assinatura e cobrança.
 * Só lê: não altera nada no banco nem no Asaas. CPF/CNPJ e telefone saem mascarados.
 *
 *   php artisan exibomais:investigar-loja email@exemplo.com
 *   php artisan exibomais:investigar-loja email@exemplo.com --asaas   (consulta também o Asaas, só leitura)
 */
class InvestigateStore extends Command
{
    protected $signature = 'exibomais:investigar-loja
        {email : E-mail do usuário dono ou da equipe}
        {--asaas : Consulta também o cliente, a assinatura e as cobranças no Asaas (só leitura, usa as chaves do .env)}';

    protected $description = 'Gera um relatório da loja de um usuário (assinatura e cobranças) para investigar problemas';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('Usuário não encontrado.');

            return self::FAILURE;
        }

        $report = [
            'gerado_em' => now()->toDateTimeString(),
            'ambiente_local' => [
                'app_env' => app()->environment(),
                'asaas_url' => config('services.asaas.url'),
                'asaas_sandbox' => str_contains((string) config('services.asaas.url'), 'sandbox'),
            ],
            'usuario' => [
                'id' => $user->id,
                'nome' => $user->name,
                'email' => $user->email,
                'criado_em' => (string) $user->created_at,
                'email_verificado_em' => (string) $user->email_verified_at,
                'termos_aceitos_em' => (string) $user->terms_accepted_at,
            ],
            'lojas' => $user->stores()->with('plan')->get()->map(fn (Store $store) => $this->store($store))->all(),
        ];

        $path = storage_path('app/investigacao-'.$user->id.'.json');
        file_put_contents($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $this->info('Relatório salvo em: '.$path);

        foreach ($report['lojas'] as $s) {
            $this->line('');
            $this->line("<options=bold>{$s['nome']}</> ({$s['endereco']}) · papel: {$s['papel']}");
            $this->line("Situação: {$s['assinatura']['status']} · tem assinatura: ".($s['assinatura']['tem_assinatura'] ? 'sim' : 'não')
                .' · vitrine no ar: '.($s['vitrine_no_ar'] ? 'sim' : 'não'));
            $this->line('Asaas: cliente '.($s['assinatura']['asaas_customer_id'] ?? '—').' · assinatura '.($s['assinatura']['asaas_subscription_id'] ?? '—')
                .' · forma: '.($s['assinatura']['forma_de_pagamento'] ?? '—'));
            $this->line('Cobranças no banco: '.count($s['cobrancas']));
        }

        return self::SUCCESS;
    }

    protected function store(Store $store): array
    {
        $data = [
            'id' => $store->id,
            'nome' => $store->name,
            'endereco' => $store->slug,
            'papel' => $store->pivot?->role,
            'criada_em' => (string) $store->created_at,
            'ativa' => (bool) $store->is_active,
            'vitrine_no_ar' => $store->hasActiveAccess(),
            'plano' => $store->plan ? ['id' => $store->plan->id, 'nome' => $store->plan->name, 'preco' => (float) $store->plan->price, 'dias_teste' => $store->plan->trial_days] : null,
            'assinatura' => [
                'status' => $store->subscription_status?->value,
                'tem_assinatura' => $store->hasSubscription(),
                'teste_termina_em' => (string) $store->trial_ends_at,
                'acesso_ate' => (string) $store->access_until,
                'em_atraso_desde' => (string) $store->past_due_since,
                'asaas_customer_id' => $store->asaas_customer_id,
                'asaas_subscription_id' => $store->asaas_subscription_id,
                'forma_de_pagamento' => $store->billing_method,
                'cartao' => trim(($store->card_brand ?? '').' '.($store->card_last_digits ? '•••• '.$store->card_last_digits : '')) ?: null,
                'cartao_recusado_em' => (string) $store->card_refused_at,
            ],
            'dados_de_cobranca' => [
                'nome' => $store->billing_name,
                'documento' => $this->maskDocument($store->billing_document),
                'documento_valido' => filled($store->billing_document) ? Document::isValid((string) $store->billing_document) : null,
                'email' => $store->billing_email,
                'telefone' => $this->maskPhone($store->billing_phone),
            ],
            'cobrancas' => $store->subscriptionPayments()->orderBy('due_date')->get()
                ->map(fn ($p) => [
                    'asaas_payment_id' => $p->asaas_payment_id,
                    'status' => $p->status,
                    'forma' => $p->billing_type,
                    'valor' => (float) $p->value,
                    'vencimento' => (string) $p->due_date?->toDateString(),
                    'pago_em' => (string) $p->paid_at?->toDateString(),
                    'link' => $p->invoice_url,
                    'criada_em' => (string) $p->created_at,
                ])->all(),
            'avisos_enviados' => DB::table('subscription_notices')->where('store_id', $store->id)->orderBy('created_at')
                ->get(['type', 'reference', 'created_at'])->map(fn ($n) => (array) $n)->all(),
        ];

        if ($this->option('asaas')) {
            $data['no_asaas'] = $this->asaas($store);
        }

        return $data;
    }

    /**
     * Só leitura no Asaas: cliente, assinatura e cobranças da assinatura.
     */
    protected function asaas(Store $store): array
    {
        $asaas = app(AsaasClient::class);
        $out = ['conta' => str_contains((string) config('services.asaas.url'), 'sandbox') ? 'sandbox' : 'producao'];

        $try = function (callable $fn) {
            try {
                return $fn();
            } catch (Throwable $e) {
                return ['erro' => $e->getMessage()];
            }
        };

        $out['cliente'] = $store->asaas_customer_id
            ? $try(fn () => ($c = $asaas->getCustomer($store->asaas_customer_id)) === null
                ? 'NÃO EXISTE nesta conta do Asaas'
                : ['id' => $c['id'] ?? null, 'nome' => $c['name'] ?? null, 'email' => $c['email'] ?? null, 'removido' => $c['deleted'] ?? false])
            : null;

        $out['assinatura'] = $store->asaas_subscription_id
            ? $try(fn () => ($s = $asaas->getSubscription($store->asaas_subscription_id)) === null
                ? 'NÃO EXISTE (ou foi removida/inativada) nesta conta do Asaas'
                : array_intersect_key($s, array_flip(['id', 'status', 'billingType', 'value', 'nextDueDate', 'cycle', 'deleted', 'dateCreated', 'creditCard'])))
            : null;

        $out['cobrancas'] = $store->asaas_subscription_id
            ? $try(fn () => array_map(fn ($p) => array_intersect_key($p, array_flip([
                'id', 'status', 'billingType', 'value', 'dueDate', 'paymentDate', 'confirmedDate', 'invoiceUrl', 'deleted', 'creditCard',
            ])), $asaas->subscriptionPayments($store->asaas_subscription_id)))
            : null;

        return $out;
    }

    protected function maskDocument(?string $doc): ?string
    {
        $d = Document::digits((string) $doc);

        return $d === '' ? null : substr($d, 0, 3).str_repeat('*', max(0, strlen($d) - 5)).substr($d, -2).' ('.(strlen($d) === 14 ? 'CNPJ' : (strlen($d) === 11 ? 'CPF' : strlen($d).' dígitos')).')';
    }

    protected function maskPhone(?string $phone): ?string
    {
        $d = preg_replace('/\D/', '', (string) $phone);

        return $d === '' ? null : substr($d, 0, 2).str_repeat('*', max(0, strlen($d) - 4)).substr($d, -2).' ('.strlen($d).' dígitos)';
    }
}
