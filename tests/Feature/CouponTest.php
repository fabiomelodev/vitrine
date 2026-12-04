<?php

namespace Tests\Feature;

use App\Actions\PlaceOrder;
use App\Filament\Painel\Resources\Coupons\Pages\ManageCoupons;
use App\Livewire\Storefront\CartDrawer;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\Store;
use App\Support\Cart;
use App\Support\CartCoupon;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class CouponTest extends TestCase
{
    use RefreshDatabase;

    protected Store $store;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        Notification::fake();

        $this->store = Store::where('slug', 'atelierlume')->firstOrFail();
        $this->product = Product::where('slug', 'bolsa-tote-couro-cru')->with('variants')->firstOrFail();
        $this->product->update(['price' => 200]);
    }

    protected function coupon(array $attributes = []): Coupon
    {
        return $this->store->coupons()->create([
            'code' => 'verao 10',
            'type' => Coupon::PERCENT,
            'value' => 10,
            ...$attributes,
        ]);
    }

    protected function addToCart(int $qty = 1): void
    {
        Cart::for($this->store)->add($this->product->id, $this->product->variants->first()?->id, $qty);
    }

    public function test_rules_and_discount_math(): void
    {
        $coupon = $this->coupon(['min_subtotal' => 150]);

        $this->assertSame('VERAO10', $coupon->code);
        $this->assertSame(20.0, $coupon->discountFor(200));
        $this->assertStringContainsString('Faltam R$ 50,00', $coupon->problem(100));
        $this->assertNull($coupon->problem(200));

        $fixed = $this->coupon(['code' => 'MENOS30', 'type' => Coupon::FIXED, 'value' => 30]);
        $this->assertSame(20.0, $fixed->discountFor(20)); // nunca passa do valor das peças
        $this->assertSame('R$ 30,00 de desconto', $fixed->label());

        $this->assertStringContainsString('expirou', $this->coupon(['code' => 'VELHO', 'ends_at' => now()->subDay()])->problem(200));
        $this->assertNull($this->coupon(['code' => 'HOJE', 'ends_at' => now()->toDateString()])->problem(200));
        $this->assertStringContainsString('esgotou', $this->coupon(['code' => 'ESGOTADO', 'max_uses' => 1])->forceFill(['uses' => 1])->problem(200));
    }

    public function test_order_gets_discount_message_and_counts_use(): void
    {
        $coupon = $this->coupon(['max_uses' => 1]);
        $this->addToCart(2); // R$ 400

        $this->assertNull(CartCoupon::for($this->store)->apply('Verao10'));

        $order = app(PlaceOrder::class)->handle($this->store, Cart::for($this->store)->lines(), 'Ana', '(11) 91234-5678', CartCoupon::for($this->store)->current());

        $this->assertEquals(400, $order->subtotal);
        $this->assertEquals(40, $order->discount);
        $this->assertEquals(360, $order->total);
        $this->assertSame('VERAO10', $order->coupon_code);
        $this->assertStringContainsString('Cupom VERAO10: -R$ 40,00', $order->whatsapp_message);
        $this->assertStringContainsString('Total estimado: R$ 360,00', $order->whatsapp_message);
        $this->assertSame(1, $coupon->fresh()->uses);

        // Limite atingido: o próximo pedido sai sem desconto.
        $second = app(PlaceOrder::class)->handle($this->store, Cart::for($this->store)->lines(), 'Bia', '(11) 91234-5679', $coupon->fresh());
        $this->assertEquals(0, $second->discount);
        $this->assertNull($second->coupon_code);
    }

    public function test_cart_drawer_applies_coupon_and_sends_order(): void
    {
        $this->coupon();
        $this->addToCart();

        Livewire::test(CartDrawer::class, ['storeId' => $this->store->id, 'inline' => true])
            ->assertSee('Tem cupom de desconto?')
            ->set('couponCode', 'NAOEXISTE')
            ->call('applyCoupon')
            ->assertSet('couponError', 'Cupom não encontrado. Confira o código.')
            ->set('couponCode', 'verao10')
            ->call('applyCoupon')
            ->assertSet('couponError', null)
            ->assertSee('Cupom VERAO10')
            ->assertSee('Desconto (VERAO10)')
            ->call('startCheckout')
            ->set('name', 'Ana Souza')
            ->set('phone', '(11) 91234-5678')
            ->call('submit');

        $order = $this->store->orders()->latest('id')->firstOrFail();
        $this->assertEquals(20, $order->discount);
        $this->assertNull(CartCoupon::for($this->store)->current(), 'Cupom sai da sacola depois do pedido.');
    }

    public function test_link_applies_coupon_and_cart_hides_field_without_coupons(): void
    {
        Livewire::test(CartDrawer::class, ['storeId' => $this->store->id, 'inline' => true])
            ->assertDontSee('Tem cupom de desconto?');

        $this->coupon();

        $this->get('/atelierlume?cupom=verao10')->assertOk()->assertSee('Cupom VERAO10 aplicado');
        $this->assertSame('VERAO10', CartCoupon::for($this->store)->current()?->code);

        $this->get('/atelierlume?cupom=XYZ')->assertOk()->assertSee('Cupom não encontrado');
    }

    public function test_panel_lists_coupons_with_share_link(): void
    {
        $coupon = $this->coupon();
        $owner = $this->store->users()->firstOrFail();

        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('painel'));
        Filament::setTenant($this->store);

        $this->get('/painel/atelierlume/cupons')->assertOk()->assertSee('VERAO10')->assertSee('Valendo');
        $this->assertSame(url('atelierlume').'?cupom=VERAO10', $coupon->shareUrl());

        Livewire::test(ManageCoupons::class)->assertCanSeeTableRecords([$coupon]);
    }
}
