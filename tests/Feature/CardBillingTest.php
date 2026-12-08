<?php

namespace Tests\Feature;

use App\Actions\Billing\CancelSubscription;
use App\Actions\Billing\SetupCardBilling;
use App\Enums\StoreRole;
use App\Enums\SubscriptionStatus;
use App\Filament\Painel\Pages\Subscription;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class CardBillingTest extends TestCase
{
    use RefreshDatabase;

    protected Store $store;

    protected User $owner;

    protected array $card = [
        'holder_name' => 'MARIA L SILVA',
        'number' => '4111111111111111',
        'expiry_month' => '08',
        'expiry_year' => '2030',
        'cvv' => '123',
        'postal_code' => '08700-000',
        'address_number' => '120',
    ];

    protected array $billing = [
        'billing_name' => 'Maria Lojista',
        'billing_document' => '52998224725',
        'billing_email' => 'maria@example.com',
        'billing_phone' => '(11) 98888-7777',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        config([
            'services.asaas.key' => 'test-key',
            'services.asaas.url' => 'https://api-sandbox.asaas.com/v3',
            'services.asaas.webhook_token' => 'segredo-webhook',
        ]);

        $this->owner = User::factory()->create();
        $this->store = Store::create(['name' => 'Loja Cartão', 'slug' => 'loja-cartao', 'whatsapp' => '(11) 98888-7777']);
        $this->store->users()->attach($this->owner, ['role' => StoreRole::Owner->value]);
        $this->store->refresh();
    }

    public function test_new_card_subscription_during_trial_charges_at_trial_end(): void
    {
        Http::fake([
            '*/customers' => Http::response(['id' => 'cus_c1']),
            '*/subscriptions/sub_c1/payments' => Http::response(['data' => []]),
            '*/subscriptions' => Http::response(['id' => 'sub_c1', 'status' => 'ACTIVE']),
        ]);

        app(SetupCardBilling::class)->handle($this->store, $this->card, $this->billing, '200.100.50.25');

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/subscriptions')
            && $request->method() === 'POST'
            && $request['billingType'] === 'CREDIT_CARD'
            && $request['creditCard']['number'] === '4111111111111111'
            && $request['creditCardHolderInfo']['postalCode'] === '08700000'
            && $request['creditCardHolderInfo']['cpfCnpj'] === '52998224725'
            && $request['remoteIp'] === '200.100.50.25'
            && $request['nextDueDate'] === $this->store->trial_ends_at->toDateString());

        $store = $this->store->fresh();
        $this->assertSame('sub_c1', $store->asaas_subscription_id);
        $this->assertSame(SetupCardBilling::METHOD_CARD, $store->billing_method);
        $this->assertSame('VISA', $store->card_brand);
        $this->assertSame('1111', $store->card_last_digits);
        $this->assertSame(SubscriptionStatus::Trialing, $store->subscription_status);
        $this->assertTrue($store->hasSubscription());
    }

    public function test_switching_from_invoice_to_card_keeps_paid_period_and_cancels_old_subscription(): void
    {
        $paidUntil = now()->addDays(10)->startOfDay();

        $this->store->forceFill([
            'subscription_status' => SubscriptionStatus::Active,
            'asaas_customer_id' => 'cus_old',
            'asaas_subscription_id' => 'sub_old',
            'billing_method' => SetupCardBilling::METHOD_INVOICE,
            'access_until' => $paidUntil,
        ])->save();

        Http::fake(fn ($request) => match (true) {
            $request->method() === 'GET' && str_ends_with($request->url(), '/customers/cus_old') => Http::response(['id' => 'cus_old']),
            $request->method() === 'GET' && str_ends_with($request->url(), '/subscriptions/sub_old') => Http::response(['id' => 'sub_old', 'status' => 'ACTIVE']),
            $request->method() === 'DELETE' && str_ends_with($request->url(), '/subscriptions/sub_old') => Http::response(['deleted' => true]),
            str_ends_with($request->url(), '/subscriptions/sub_new/payments') => Http::response(['data' => []]),
            str_ends_with($request->url(), '/subscriptions') => Http::response(['id' => 'sub_new', 'creditCard' => ['creditCardNumber' => '1111', 'creditCardBrand' => 'VISA']]),
            default => Http::response([], 404),
        });

        app(SetupCardBilling::class)->handle($this->store->fresh(), $this->card, $this->billing, '200.100.50.25');

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/subscriptions')
            && $request['nextDueDate'] === $paidUntil->toDateString());
        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/subscriptions/sub_old'));
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/customers'));

        $store = $this->store->fresh();
        $this->assertSame('sub_new', $store->asaas_subscription_id);
        $this->assertSame(SubscriptionStatus::Active, $store->subscription_status);
        $this->assertSame($paidUntil->toDateString(), $store->access_until->toDateString());
    }

    public function test_replacing_card_does_not_create_new_subscription(): void
    {
        $this->store->forceFill([
            'subscription_status' => SubscriptionStatus::Active,
            'asaas_customer_id' => 'cus_1',
            'asaas_subscription_id' => 'sub_card',
            'billing_method' => SetupCardBilling::METHOD_CARD,
            'card_brand' => 'VISA',
            'card_last_digits' => '1111',
            'access_until' => now()->addDays(20),
        ])->save();

        Http::fake([
            '*/subscriptions/sub_card/updateCreditCard' => Http::response(['id' => 'sub_card', 'creditCard' => ['creditCardNumber' => '4444', 'creditCardBrand' => 'MASTERCARD']]),
            '*/subscriptions/sub_card' => Http::response(['id' => 'sub_card', 'status' => 'ACTIVE']),
            '*/customers/cus_1' => Http::response(['id' => 'cus_1']),
        ]);

        app(SetupCardBilling::class)->handle($this->store->fresh(), [...$this->card, 'number' => '5555555555554444'], $this->billing, '200.100.50.25');

        // Só confere a assinatura e o cliente (GET) e troca o cartão: nada de assinatura nova.
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/subscriptions/sub_card/updateCreditCard'));
        Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/subscriptions'));

        $store = $this->store->fresh();
        $this->assertSame('sub_card', $store->asaas_subscription_id);
        $this->assertSame('MASTERCARD', $store->card_brand);
        $this->assertSame('4444', $store->card_last_digits);
    }

    public function test_card_helpers(): void
    {
        $this->assertTrue(SetupCardBilling::luhn('4111111111111111'));
        $this->assertFalse(SetupCardBilling::luhn('4111111111111112'));
        $this->assertSame('MASTERCARD', SetupCardBilling::detectBrand('5555555555554444'));
        $this->assertSame('AMEX', SetupCardBilling::detectBrand('378282246310005'));
        $this->assertSame('Visa', SetupCardBilling::brandLabel('VISA'));
    }

    public function test_page_validates_card_and_never_keeps_card_data(): void
    {
        Http::fake();

        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('painel'));
        Filament::setTenant($this->store);

        Livewire::test(Subscription::class)
            ->set('billing_document', '529.982.247-25')
            ->set('billing_phone', '(11) 98888-7777')
            ->set('card_holder', 'MARIA')
            ->set('card_number', '4111 1111 1111 1112')
            ->set('card_expiry', '01/20')
            ->set('card_cvv', '123')
            ->set('card_postal_code', '08700-000')
            ->set('card_address_number', '120')
            ->call('subscribe')
            ->assertHasErrors(['card_number', 'card_expiry'])
            ->assertSet('card_number', '')
            ->assertSet('card_cvv', '');

        Http::assertNothingSent();

        $this->get('/painel/loja-cartao/assinatura')->assertOk()->assertSee('Forma de pagamento')->assertSee('Cartão de crédito');
    }

    public function test_ids_from_sandbox_are_forgotten_and_recreated_in_production(): void
    {
        // Loja testada no sandbox: cliente e assinatura não existem na conta de produção.
        $this->store->forceFill([
            'subscription_status' => SubscriptionStatus::Trialing,
            'asaas_customer_id' => 'cus_sandbox',
            'asaas_subscription_id' => 'sub_sandbox',
            'billing_method' => SetupCardBilling::METHOD_CARD,
        ])->save();

        Http::fake(fn ($request) => match (true) {
            $request->method() === 'GET' && str_contains($request->url(), '/customers/cus_sandbox') => Http::response(['errors' => [['code' => 'invalid_object', 'description' => 'Não encontrado']]], 404),
            $request->method() === 'GET' && str_contains($request->url(), '/subscriptions/sub_sandbox') => Http::response(['errors' => [['code' => 'invalid_object', 'description' => 'Não encontrado']]], 404),
            $request->method() === 'POST' && str_ends_with($request->url(), '/customers') => Http::response(['id' => 'cus_prod']),
            str_ends_with($request->url(), '/subscriptions/sub_prod/payments') => Http::response(['data' => []]),
            $request->method() === 'POST' && str_ends_with($request->url(), '/subscriptions') => Http::response(['id' => 'sub_prod', 'creditCard' => ['creditCardNumber' => '1111', 'creditCardBrand' => 'VISA']]),
            default => Http::response([], 404),
        });

        app(SetupCardBilling::class)->handle($this->store->fresh(), $this->card, $this->billing, '200.100.50.25');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'sub_sandbox/updateCreditCard'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/subscriptions') && $request['customer'] === 'cus_prod');

        $store = $this->store->fresh();
        $this->assertSame('cus_prod', $store->asaas_customer_id);
        $this->assertSame('sub_prod', $store->asaas_subscription_id);
    }

    public function test_cancel_during_trial_and_subscribe_again_keeps_the_trial(): void
    {
        $this->store->forceFill([
            'asaas_customer_id' => 'cus_t',
            'asaas_subscription_id' => 'sub_t1',
            'billing_method' => SetupCardBilling::METHOD_CARD,
        ])->save();
        $this->store->subscriptionPayments()->create([
            'asaas_payment_id' => 'pay_t1', 'status' => 'PENDING', 'value' => 49.90, 'due_date' => $this->store->trial_ends_at->toDateString(),
        ]);

        Http::fake(fn ($request) => match (true) {
            $request->method() === 'DELETE' && str_ends_with($request->url(), '/subscriptions/sub_t1') => Http::response(['deleted' => true]),
            $request->method() === 'GET' && str_ends_with($request->url(), '/customers/cus_t') => Http::response(['id' => 'cus_t']),
            str_ends_with($request->url(), '/subscriptions/sub_t2/payments') => Http::response(['data' => []]),
            $request->method() === 'POST' && str_ends_with($request->url(), '/subscriptions') => Http::response(['id' => 'sub_t2']),
            default => Http::response([], 404),
        });

        app(CancelSubscription::class)->handle($this->store->fresh());
        app(SetupCardBilling::class)->handle($this->store->fresh(), $this->card, $this->billing, '200.100.50.25');

        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/subscriptions')
            && $request['nextDueDate'] === $this->store->trial_ends_at->toDateString());

        $store = $this->store->fresh();
        $this->assertSame('sub_t2', $store->asaas_subscription_id);
        $this->assertSame(SubscriptionStatus::Trialing, $store->subscription_status, 'Nada foi pago: continua em teste, não "ativa".');
        $this->assertNull($store->access_until);
    }

    public function test_cancel_works_when_subscription_no_longer_exists_in_asaas(): void
    {
        $this->store->forceFill(['asaas_customer_id' => 'cus_sandbox', 'asaas_subscription_id' => 'sub_sandbox'])->save();

        Http::fake(['*/subscriptions/sub_sandbox' => Http::response(['errors' => [['description' => 'Não encontrado']]], 404)]);

        app(CancelSubscription::class)->handle($this->store->fresh());

        $store = $this->store->fresh();
        $this->assertSame(SubscriptionStatus::Canceled, $store->subscription_status);
        $this->assertNull($store->asaas_subscription_id);
    }

    public function test_page_forgets_sandbox_ids_and_offers_to_subscribe_again(): void
    {
        // Teste acabou e a assinatura guardada é do sandbox: não existe na conta em uso.
        $this->store->forceFill([
            'trial_ends_at' => now()->subDays(6),
            'asaas_customer_id' => 'cus_sandbox',
            'asaas_subscription_id' => 'sub_sandbox',
        ])->save();
        $this->store->subscriptionPayments()->create([
            'asaas_payment_id' => 'pay_sandbox', 'status' => 'PENDING', 'value' => 49.90, 'due_date' => now()->toDateString(),
            'invoice_url' => 'https://sandbox.asaas.com/i/pay_sandbox',
        ]);

        Http::fake(['*' => Http::response(['errors' => [['description' => 'Não encontrado']]], 404)]);

        $this->actingAs($this->owner)
            ->get('/painel/loja-cartao/assinatura')
            ->assertOk()
            ->assertSee('Se ainda estiver no teste')
            ->assertDontSee('Cancelar assinatura')
            ->assertDontSee('sandbox.asaas.com');

        $store = $this->store->fresh();
        $this->assertNull($store->asaas_subscription_id);
        $this->assertNull($store->asaas_customer_id);
        $this->assertSame(0, $store->subscriptionPayments()->count());
    }

    public function test_page_explains_that_nothing_was_charged_during_trial(): void
    {
        $this->store->forceFill([
            'asaas_customer_id' => 'cus_c1',
            'asaas_subscription_id' => 'sub_c1',
            'billing_method' => SetupCardBilling::METHOD_CARD,
        ])->save();
        $this->store->subscriptionPayments()->create([
            'asaas_payment_id' => 'pay_c1', 'status' => 'PENDING', 'value' => 49.90, 'due_date' => $this->store->trial_ends_at->toDateString(),
        ]);

        Http::fake([
            '*/customers/cus_c1' => Http::response(['id' => 'cus_c1']),
            '*/subscriptions/sub_c1' => Http::response(['id' => 'sub_c1', 'status' => 'ACTIVE']),
        ]);

        $this->actingAs($this->owner)
            ->get('/painel/loja-cartao/assinatura')
            ->assertOk()
            ->assertSee('Nada foi cobrado hoje.')
            ->assertSee('será cobrada no cartão em', false)
            ->assertSee($this->store->trial_ends_at->format('d/m/Y'));
    }

    public function test_deleted_payment_webhook_removes_the_open_charge(): void
    {
        $this->store->forceFill(['asaas_customer_id' => 'cus_c1', 'asaas_subscription_id' => 'sub_new'])->save();
        $this->store->subscriptionPayments()->create(['asaas_payment_id' => 'pay_old', 'status' => 'PENDING', 'value' => 49.90, 'due_date' => now()->toDateString()]);
        $this->store->subscriptionPayments()->create(['asaas_payment_id' => 'pay_paid', 'status' => 'RECEIVED', 'value' => 49.90, 'due_date' => now()->subMonth()->toDateString()]);

        $headers = ['asaas-access-token' => 'segredo-webhook'];
        $this->postJson('/webhooks/asaas', ['event' => 'PAYMENT_DELETED', 'payment' => ['id' => 'pay_old', 'subscription' => 'sub_old', 'customer' => 'cus_c1', 'status' => 'PENDING']], $headers)->assertOk();
        $this->postJson('/webhooks/asaas', ['event' => 'PAYMENT_DELETED', 'payment' => ['id' => 'pay_paid', 'subscription' => 'sub_old', 'customer' => 'cus_c1']], $headers)->assertOk();

        $this->assertSame(['pay_paid'], $this->store->subscriptionPayments()->pluck('asaas_payment_id')->all());
    }
}
