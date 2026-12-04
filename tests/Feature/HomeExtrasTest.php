<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\PlatformSettings;
use App\Filament\Admin\Resources\Testimonials\Pages\ManageTestimonials;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Testimonial;
use App\Models\User;
use App\Support\Platform;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HomeExtrasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_home_hides_demo_link_and_testimonials_when_empty(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertDontSee('Ver uma loja de exemplo')
            ->assertDontSee('id="depoimentos"', false);
    }

    public function test_admin_picks_demo_store_and_home_links_to_it(): void
    {
        $admin = User::where('email', 'admin@exibomais.test')->firstOrFail();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(PlatformSettings::class)
            ->set('demo_store', 'atelierlume')
            ->call('saveDemo')
            ->assertHasNoErrors();

        $this->assertSame('atelierlume', Setting::get('demo_store'));
        $this->assertSame(url('atelierlume'), Platform::demoStoreUrl());

        $this->get('/')->assertSee('Ver uma loja de exemplo')->assertSee(url('atelierlume'));

        Livewire::test(PlatformSettings::class)
            ->set('demo_store', 'nao-existe')
            ->call('saveDemo')
            ->assertHasErrors('demo_store');
    }

    public function test_demo_link_hidden_when_store_is_offline(): void
    {
        Setting::set('demo_store', 'atelierlume');
        Store::where('slug', 'atelierlume')->update(['is_active' => false]);

        $this->assertNull(Platform::demoStoreUrl());
        $this->get('/')->assertDontSee('Ver uma loja de exemplo');
    }

    public function test_published_testimonials_show_on_home(): void
    {
        Testimonial::create(['name' => 'Maria Lopes', 'store_name' => 'Ateliê Maria', 'city' => 'Mogi das Cruzes/SP', 'text' => 'Os pedidos chegam prontos.', 'sort' => 1]);
        Testimonial::create(['name' => 'Rascunho', 'text' => 'Ainda não aprovado.', 'is_published' => false]);

        $this->get('/')
            ->assertSee('id="depoimentos"', false)
            ->assertSee('Os pedidos chegam prontos.')
            ->assertSee('Ateliê Maria · Mogi das Cruzes/SP')
            ->assertSee('ML')
            ->assertDontSee('Ainda não aprovado.');
    }

    public function test_admin_testimonials_page_renders(): void
    {
        $admin = User::where('email', 'admin@exibomais.test')->firstOrFail();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Testimonial::create(['name' => 'Maria Lopes', 'text' => 'Os pedidos chegam prontos.']);

        $this->get('/admin/depoimentos')->assertOk();
        Livewire::test(ManageTestimonials::class)->assertSee('Maria Lopes');
    }
}
