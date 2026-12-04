<?php

namespace Tests\Feature;

use App\Livewire\Storefront\CartDrawer;
use App\Livewire\Storefront\ProductOptions;
use App\Models\Product;
use App\Models\Store;
use App\Support\Cart;
use App\Support\StoreAnalytics;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class StoreAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        $this->store = Store::where('slug', 'atelierlume')->firstOrFail();
    }

    public function test_nothing_is_loaded_without_ids(): void
    {
        $this->get('/atelierlume')->assertOk()->assertDontSee('fbevents.js')->assertDontSee('googletagmanager');
    }

    public function test_pixel_and_analytics_load_with_product_view_event(): void
    {
        $this->store->update(['meta_pixel_id' => '123456789012345', 'ga_measurement_id' => 'G-AB12CD34EF']);
        $product = Product::where('store_id', $this->store->id)->where('is_visible', true)->firstOrFail();

        $this->get('/atelierlume/p/'.$product->slug)
            ->assertOk()
            ->assertSee('connect.facebook.net/en_US/fbevents.js', false)
            ->assertSee('gtag/js?id=G-AB12CD34EF', false)
            ->assertSee("'123456789012345'", false)
            ->assertSee("window.exiboTrack('view_item'", false);
    }

    public function test_invalid_ids_are_ignored_and_team_is_not_tracked(): void
    {
        $this->store->update(['meta_pixel_id' => '<script>', 'ga_measurement_id' => 'UA-123']);
        $this->assertFalse(StoreAnalytics::enabled($this->store->fresh()));

        $this->store->update(['meta_pixel_id' => '123456789012345']);
        $this->actingAs($this->store->users()->firstOrFail())
            ->get('/atelierlume')->assertOk()->assertDontSee('fbevents.js');
    }

    public function test_cart_events_are_dispatched_to_the_browser(): void
    {
        $this->store->update(['meta_pixel_id' => '123456789012345']);
        $product = Product::where('slug', 'bolsa-tote-couro-cru')->with('variants')->firstOrFail();
        $variant = $product->variants->firstWhere('is_available', true);

        $options = Livewire::test(ProductOptions::class, ['storeId' => $this->store->id, 'productId' => $product->id]);
        if ($variant?->color) {
            $options->call('selectColor', $variant->color);
        }
        if ($variant?->size) {
            $options->call('selectSize', $variant->size);
        }
        $options->call('addToCart')
            ->assertDispatched('storefront-track', fn ($name, $params) => $params['event'] === 'add_to_cart'
                && $params['params']['items'][0]['id'] === (string) $product->id);

        Cart::for($this->store)->add($product->id, $variant?->id, 1);

        Livewire::test(CartDrawer::class, ['storeId' => $this->store->id, 'inline' => true])
            ->call('startCheckout')
            ->assertDispatched('storefront-track', fn ($name, $params) => $params['event'] === 'begin_checkout');
    }

    public function test_order_page_sends_purchase_only_right_after_ordering(): void
    {
        $this->store->update(['ga_measurement_id' => 'G-AB12CD34EF']);
        $order = $this->store->orders()->create(['customer_name' => 'Ana', 'customer_phone' => '11912345678', 'subtotal' => 100, 'total' => 100]);

        $this->withSession(['order.just_placed' => $order->public_token])
            ->get("/atelierlume/pedido/{$order->public_token}")
            ->assertSee("window.exiboTrack('purchase'", false)
            ->assertSee($order->code, false);

        // Abrir o link de novo depois não conta outra compra.
        $this->get("/atelierlume/pedido/{$order->public_token}")->assertDontSee("window.exiboTrack('purchase'", false);
    }
}
