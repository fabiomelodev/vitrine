<?php

namespace Tests\Feature;

use App\Filament\Painel\Resources\Orders\OrderResource;
use App\Filament\Painel\Resources\Orders\Schemas\OrderForm;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderPhotosTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_items_show_the_photo_of_the_chosen_color(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $store = Store::where('slug', 'atelierlume')->firstOrFail();
        $product = Product::where('store_id', $store->id)->firstOrFail();

        Storage::disk('public')->put('stores/1/products/geral.jpg', 'x');
        Storage::disk('public')->put('stores/1/products/azul.jpg', 'x');
        $product->update([
            'images' => ['stores/1/products/geral.jpg'],
            'color_images' => ['Azul' => ['stores/1/products/azul.jpg']],
        ]);

        $order = $store->orders()->create(['customer_name' => 'Ana', 'customer_phone' => '11900000000', 'total' => 100]);
        $blue = $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'color' => 'Azul', 'size' => 'M', 'quantity' => 1, 'unit_price' => 100, 'total' => 100]);
        $other = $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'color' => 'Verde', 'size' => 'M', 'quantity' => 1, 'unit_price' => 100, 'total' => 100]);
        $deleted = $order->items()->create(['product_id' => null, 'product_name' => 'Peça apagada', 'quantity' => 1, 'unit_price' => 50, 'total' => 50]);

        $this->assertSame('stores/1/products/azul.jpg', OrderForm::photoPath($blue));
        $this->assertSame('stores/1/products/geral.jpg', OrderForm::photoPath($other));
        $this->assertNull(OrderForm::photoPath($deleted));

        $owner = User::where('email', 'lojista@exibomais.test')->firstOrFail();

        $this->actingAs($owner)
            ->get(OrderResource::getUrl('edit', ['record' => $order], panel: 'painel', tenant: $store))
            ->assertOk()
            ->assertSee(Storage::disk('public')->url('stores/1/products/azul.jpg'), false)
            ->assertSee('Peça apagada');
    }
}
