<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductStoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_story_page_renders_with_product_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        $store = Store::where('slug', 'atelierlume')->firstOrFail();
        $product = Product::where('store_id', $store->id)->firstOrFail();

        $this->actingAs($store->users()->firstOrFail())
            ->get("/painel/atelierlume/products/{$product->id}/stories")
            ->assertOk()
            ->assertSee('Imagem para stories')
            ->assertSee('js/story-maker.js', false)
            ->assertSee(url("atelierlume/p/{$product->slug}").'?utm_source=instagram', false);

        $this->assertFileExists(public_path('js/story-maker.js'));
    }

    public function test_other_store_product_is_not_accessible(): void
    {
        $this->seed(DatabaseSeeder::class);
        $store = Store::where('slug', 'atelierlume')->firstOrFail();
        $other = Store::create(['name' => 'Outra', 'slug' => 'outra-loja', 'whatsapp' => '(11) 98888-7777']);
        $foreign = $other->products()->create(['name' => 'Peça de outra loja', 'price' => 10]);

        $this->actingAs($store->users()->firstOrFail())
            ->get("/painel/atelierlume/products/{$foreign->id}/stories")
            ->assertNotFound();
    }
}
