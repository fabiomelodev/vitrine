<?php

namespace Tests\Feature;

use App\Models\Store;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_menu_follows_the_requested_order(): void
    {
        $this->seed(DatabaseSeeder::class);
        $store = Store::where('slug', 'atelierlume')->firstOrFail();

        $this->actingAs($store->users()->firstOrFail())
            ->get('/painel/atelierlume')
            ->assertOk()
            ->assertSeeInOrder([
                'Painel de controle',
                'Análise', 'Métricas',
                'Produtos e Mídias', 'Pedidos', 'Produtos', 'Categorias', 'Cupons', 'Banners',
                'Gestão', 'Equipe',
                'Outros', 'Notificações', 'Assinatura',
            ]);
    }
}
