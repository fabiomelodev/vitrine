<?php

namespace Tests\Feature;

use App\Actions\NotifyNewOrder;
use App\Enums\StoreRole;
use App\Enums\SubscriptionStatus;
use App\Filament\Painel\Pages\PushSettings;
use App\Livewire\Painel\NewOrderAlert;
use App\Models\PushSubscription;
use App\Models\Store;
use App\Models\User;
use App\Support\PushNotifier;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected Store $store;

    protected User $owner;

    protected array $subscription = [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123',
        'keys' => ['p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM', 'auth' => 'tBHItJI5svbpez7KI4CCXg'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        Notification::fake();

        config([
            'services.webpush.public_key' => 'BChave-publica-de-teste',
            'services.webpush.private_key' => 'chave-privada-de-teste',
        ]);

        $this->owner = User::factory()->create();
        $this->store = Store::create(['name' => 'Loja Push', 'slug' => 'loja-push', 'whatsapp' => '(11) 98888-7777']);
        $this->store->users()->attach($this->owner, ['role' => StoreRole::Owner->value]);
        $this->store->forceFill(['subscription_status' => SubscriptionStatus::Courtesy])->save();
    }

    public function test_browser_subscription_is_saved_once_per_device(): void
    {
        $this->assertTrue(PushNotifier::configured(), 'Instale o pacote: composer require minishlink/web-push');

        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('painel'));
        Filament::setTenant($this->store);

        Livewire::test(NewOrderAlert::class)
            ->call('subscribePush', $this->subscription, 'Chrome no Windows')
            ->assertReturned(true)
            ->call('subscribePush', $this->subscription, 'Chrome no Windows');

        $this->assertSame(1, PushSubscription::count());
        $this->assertSame($this->owner->getKey(), PushSubscription::first()->user_id);

        Livewire::test(NewOrderAlert::class)
            ->call('subscribePush', ['endpoint' => 'http://inseguro.test', 'keys' => []])
            ->assertReturned(false)
            ->call('unsubscribePush', $this->subscription['endpoint']);

        $this->assertSame(0, PushSubscription::count());
    }

    public function test_new_order_sends_push_to_store_people(): void
    {
        PushNotifier::subscribe($this->owner, $this->subscription);
        PushNotifier::subscribe(User::factory()->create(), [...$this->subscription, 'endpoint' => 'https://outra-pessoa.test/x']);

        $order = $this->store->orders()->create(['customer_name' => 'Joana', 'customer_phone' => '11900000000', 'subtotal' => 120, 'total' => 120]);

        $this->partialMock(PushNotifier::class, function ($mock) use ($order) {
            $mock->shouldReceive('deliver')
                ->once()
                ->withArgs(fn ($subs, $payload) => $subs->count() === 1 // só quem é da loja
                    && $payload['title'] === "Novo pedido #{$order->code}"
                    && str_contains($payload['body'], 'Joana')
                    && $payload['url'] === url("painel/loja-push/orders/{$order->getKey()}"))
                ->andReturn(1);
        });

        app(NotifyNewOrder::class)->handle($order);
    }

    public function test_manifest_and_service_worker_exist(): void
    {
        $this->get('/painel.webmanifest')
            ->assertOk()
            ->assertJsonPath('start_url', '/painel')
            ->assertJsonPath('display', 'standalone');

        $this->assertFileExists(public_path('painel-sw.js'));
    }

    public function test_notifications_page_sends_test_and_removes_devices(): void
    {
        $device = PushNotifier::subscribe($this->owner, $this->subscription, 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36');
        $this->assertSame('Chrome no Android', $device->deviceLabel());

        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('painel'));
        Filament::setTenant($this->store);

        $this->get('/painel/loja-push/notificacoes')->assertOk()->assertSee('Chrome no Android')->assertSee('Enviar notificação de teste');

        $this->partialMock(PushNotifier::class, function ($mock) {
            $mock->shouldReceive('deliver')
                ->once()
                ->withArgs(fn ($subs, $payload) => $subs->count() === 1 && $payload['title'] === 'Notificações ativadas')
                ->andReturn(1);
        });

        Livewire::test(PushSettings::class)
            ->call('sendTest')
            ->assertNotified('Teste enviado para 1 de 1 aparelho')
            ->call('removeDevice', $device->getKey())
            ->assertDispatched('exibo-push-removed', endpoint: $this->subscription['endpoint']);

        $this->assertSame(0, PushSubscription::count());

        // Sem aparelhos: avisa em vez de enviar.
        Livewire::test(PushSettings::class)->call('sendTest')->assertNotified('Nenhum aparelho ativado');
    }

    public function test_staff_also_sees_notifications_page(): void
    {
        $staff = User::factory()->create();
        $this->store->users()->attach($staff, ['role' => StoreRole::Staff->value]);

        $this->actingAs($staff)->get('/painel/loja-push/notificacoes')->assertOk();
    }
}
