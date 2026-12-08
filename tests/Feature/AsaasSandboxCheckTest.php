<?php

namespace Tests\Feature;

use App\Actions\Billing\HandleAsaasWebhook;
use App\Console\Commands\AsaasSandboxCheck;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AsaasSandboxCheckTest extends TestCase
{
    protected function fakeAsaas(bool $pendingSurvives = false, array $events = []): void
    {
        Http::fake(function (Request $request) use ($pendingSurvives, $events) {
            $url = $request->url();
            $method = $request->method();

            return match (true) {
                $method === 'POST' && str_ends_with($url, '/customers') => Http::response(['id' => 'cus_diag']),
                $method === 'DELETE' => Http::response(['deleted' => true]),
                $method === 'POST' && str_ends_with($url, '/subscriptions') && ($request['creditCard']['number'] ?? null) === AsaasSandboxCheck::DECLINED_CARD => Http::response(['errors' => [['description' => 'Transação não autorizada.']]], 400),
                $method === 'POST' && str_ends_with($url, '/subscriptions') && isset($request['creditCard']) => Http::response(['id' => 'sub_card', 'creditCard' => ['creditCardBrand' => 'VISA', 'creditCardNumber' => '4444']]),
                $method === 'POST' && str_ends_with($url, '/subscriptions') => Http::response(['id' => 'sub_inv']),
                str_ends_with($url, '/subscriptions/sub_inv/payments') => Http::response(['data' => [['id' => 'pay_1', 'status' => 'PENDING']]]),
                str_ends_with($url, '/payments/pay_1') => $pendingSurvives
                    ? Http::response(['id' => 'pay_1', 'status' => 'PENDING', 'deleted' => false])
                    : Http::response(['errors' => [['description' => 'Não encontrada']]], 404),
                str_ends_with($url, '/webhooks') => Http::response(['data' => [[
                    'url' => 'https://exibomais.com.br/webhooks/asaas', 'enabled' => true, 'interrupted' => false, 'events' => $events,
                ]]]),
                default => Http::response([], 404),
            };
        });
    }

    protected function allEvents(): array
    {
        return [...HandleAsaasWebhook::PAID, 'PAYMENT_OVERDUE', 'PAYMENT_DELETED', ...HandleAsaasWebhook::REVERSED, ...HandleAsaasWebhook::CARD_REFUSED, 'SUBSCRIPTION_DELETED', 'SUBSCRIPTION_INACTIVATED'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.asaas.key' => 'test-key', 'services.asaas.url' => 'https://api-sandbox.asaas.com/v3']);
    }

    public function test_refuses_to_run_outside_sandbox(): void
    {
        config(['services.asaas.url' => 'https://api.asaas.com/v3']);
        Http::fake();

        $this->artisan('asaas:diagnostico')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_everything_ok_and_test_data_is_cleaned_up(): void
    {
        $this->fakeAsaas(events: $this->allEvents());

        $this->artisan('asaas:diagnostico')
            ->expectsOutputToContain('Tudo certo')
            ->assertSuccessful();

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/customers/cus_diag'));
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_card'));
    }

    public function test_reports_surviving_charge_and_missing_events(): void
    {
        $this->fakeAsaas(pendingSurvives: true, events: ['PAYMENT_RECEIVED']);

        $this->artisan('asaas:diagnostico')
            ->expectsOutputToContain('Há itens com problema')
            ->assertFailed();
    }
}
