<?php

namespace Tests\Feature;

use App\Actions\Billing\SetupCardBilling;
use App\Enums\StoreRole;
use App\Enums\SubscriptionStatus;
use App\Models\Store;
use App\Models\User;
use App\Notifications\SubscriptionNotice;
use Database\Seeders\DatabaseSeeder;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CardRefusedTest extends TestCase
{
    use RefreshDatabase;

    protected Store $store;

    protected User $owner;

    protected array $headers = ['asaas-access-token' => 'segredo-webhook'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        config([
            'services.asaas.key' => 'test-key',
            'services.asaas.url' => 'https://api-sandbox.asaas.com/v3',
            'services.asaas.webhook_token' => 'segredo-webhook',
        ]);

        $this->owner = User::factory()->create(['email' => 'dona@loja.test']);
        $this->store = Store::create(['name' => 'Loja Cartão', 'slug' => 'loja-cartao', 'whatsapp' => '(11) 98888-7777']);
        $this->store->users()->attach($this->owner, ['role' => StoreRole::Owner->value]);
        $this->store->forceFill([
            'subscription_status' => SubscriptionStatus::Active,
            'access_until' => now()->addDays(2),
            'asaas_customer_id' => 'cus_1',
            'asaas_subscription_id' => 'sub_1',
            'billing_method' => SetupCardBilling::METHOD_CARD,
            'card_brand' => 'VISA',
            'card_last_digits' => '4444',
            'billing_email' => 'financeiro@loja.test',
        ])->save();
    }

    protected function payment(string $status): array
    {
        return [
            'id' => 'pay_1', 'customer' => 'cus_1', 'subscription' => 'sub_1', 'value' => 49.9,
            'status' => $status, 'dueDate' => now()->toDateString(), 'billingType' => 'CREDIT_CARD',
        ];
    }

    public function test_refused_card_warns_once_by_email_and_bell_without_blocking(): void
    {
        Notification::fake();

        foreach ([1, 2] as $attempt) {
            $this->postJson('/webhooks/asaas', ['event' => 'PAYMENT_CREDIT_CARD_CAPTURE_REFUSED', 'payment' => $this->payment('PENDING')], $this->headers)->assertOk();
        }

        $store = $this->store->fresh();
        $this->assertNotNull($store->card_refused_at);
        $this->assertSame(SubscriptionStatus::Active, $store->subscription_status, 'A loja não é bloqueada pela recusa.');
        $this->assertTrue($store->hasActiveAccess());

        $mails = Notification::sent(new AnonymousNotifiable, SubscriptionNotice::class, fn (SubscriptionNotice $n) => $n->type === SubscriptionNotice::CARD_REFUSED);
        $this->assertCount(1, $mails);
        $this->assertSame('Visa •••• 4444', $mails->first()->data['card']);

        Notification::assertSentToTimes($this->owner, DatabaseNotification::class, 1);
    }

    public function test_payment_or_new_card_clears_the_warning(): void
    {
        Notification::fake();

        $this->postJson('/webhooks/asaas', ['event' => 'PAYMENT_REPROVED_BY_RISK_ANALYSIS', 'payment' => $this->payment('PENDING')], $this->headers)->assertOk();
        $this->assertNotNull($this->store->fresh()->card_refused_at);

        $this->postJson('/webhooks/asaas', ['event' => 'PAYMENT_CONFIRMED', 'payment' => [...$this->payment('CONFIRMED'), 'paymentDate' => now()->toDateString()]], $this->headers)->assertOk();
        $this->assertNull($this->store->fresh()->card_refused_at);

        // Recusa de novo e troca o cartão.
        $this->postJson('/webhooks/asaas', ['event' => 'PAYMENT_CREDIT_CARD_CAPTURE_REFUSED', 'payment' => [...$this->payment('PENDING'), 'id' => 'pay_2']], $this->headers)->assertOk();
        $this->assertNotNull($this->store->fresh()->card_refused_at);

        Http::fake([
            '*/subscriptions/sub_1/updateCreditCard' => Http::response(['id' => 'sub_1', 'creditCard' => ['creditCardNumber' => '1111', 'creditCardBrand' => 'VISA']]),
            '*/subscriptions/sub_1' => Http::response(['id' => 'sub_1', 'status' => 'ACTIVE']),
            '*/customers/cus_1' => Http::response(['id' => 'cus_1']),
        ]);

        app(SetupCardBilling::class)->handle($this->store->fresh(), [
            'holder_name' => 'DONA', 'number' => '4111111111111111', 'expiry_month' => '08', 'expiry_year' => '2030',
            'cvv' => '123', 'postal_code' => '08700000', 'address_number' => '10',
        ], [
            'billing_name' => 'Dona', 'billing_document' => '52998224725', 'billing_email' => 'financeiro@loja.test', 'billing_phone' => '11988887777',
        ], '200.1.1.1');

        $store = $this->store->fresh();
        $this->assertNull($store->card_refused_at);
        $this->assertSame('1111', $store->card_last_digits);
    }

    public function test_panel_shows_banner_and_email_renders(): void
    {
        $this->store->forceFill(['card_refused_at' => now()])->save();

        $this->actingAs($this->owner)
            ->get('/painel/loja-cartao')
            ->assertOk()
            ->assertSee('foi recusado')
            ->assertSee('Trocar cartão');

        $html = (string) (new SubscriptionNotice($this->store->fresh(), SubscriptionNotice::CARD_REFUSED, ['value' => 49.9, 'card' => 'Visa •••• 4444']))
            ->toMail(new AnonymousNotifiable)
            ->render();

        $this->assertStringContainsString('não foi aprovada no cartão', $html);
        $this->assertStringContainsString('Trocar cartão', $html);
    }
}
