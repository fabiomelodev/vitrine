<?php

namespace Tests\Feature;

use App\Enums\StoreRole;
use App\Enums\SubscriptionStatus;
use App\Livewire\Painel\NewOrderAlert;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NewOrderAlertTest extends TestCase
{
    use RefreshDatabase;

    protected Store $store;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->owner = User::factory()->create();
        $this->store = Store::create(['name' => 'Loja Som', 'slug' => 'loja-som', 'whatsapp' => '(11) 98888-7777']);
        $this->store->users()->attach($this->owner, ['role' => StoreRole::Owner->value]);
        $this->store->forceFill(['subscription_status' => SubscriptionStatus::Courtesy])->save();

        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('painel'));
        Filament::setTenant($this->store);
    }

    protected function order(string $name = 'Cliente'): void
    {
        $this->store->orders()->create(['customer_name' => $name, 'customer_phone' => '11900000000', 'subtotal' => 100, 'total' => 100]);
    }

    public function test_only_alerts_orders_created_after_opening_the_panel(): void
    {
        $this->order('Antiga');

        $component = Livewire::test(NewOrderAlert::class)
            ->call('check')
            ->assertNotDispatched('exibo-new-order');

        $this->order('Joana');

        $component->call('check')
            ->assertDispatched('exibo-new-order', count: 1)
            ->call('check');

        $this->order('Ana');
        $this->order('Bia');

        $component->call('check')->assertDispatched('exibo-new-order', count: 2);
    }

    public function test_user_without_access_gets_nothing(): void
    {
        $component = Livewire::test(NewOrderAlert::class);

        $this->actingAs(User::factory()->create());
        $this->order();

        $component->call('check')->assertNotDispatched('exibo-new-order')->assertSet('storeId', null);
    }

    public function test_sound_button_shows_in_panel(): void
    {
        $this->get('/painel/loja-som')->assertOk()->assertSee('Som de pedido novo', false);
    }
}
