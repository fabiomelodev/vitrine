<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\PlatformSettings;
use App\Filament\Painel\Pages\Tenancy\RegisterStore;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Support\PlatformAnalytics;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PlatformAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    protected function enable(): void
    {
        Setting::set('platform_meta_pixel_id', '999888777666555');
        Setting::set('platform_ga_id', 'G-PLATAFORMA1');
    }

    public function test_nothing_loads_without_ids(): void
    {
        $this->get('/')->assertOk()->assertDontSee('fbevents.js');
        $this->get('/privacidade')->assertSee('A plataforma não usa cookies de publicidade');
    }

    public function test_site_and_signup_pages_load_platform_pixel_but_storefront_does_not(): void
    {
        $this->enable();

        $this->get('/')->assertOk()->assertSee("'999888777666555'", false)->assertSee('gtag/js?id=G-PLATAFORMA1', false);
        $this->get('/painel/register')->assertOk()->assertSee("'999888777666555'", false);
        $this->get('/atelierlume')->assertOk()->assertDontSee('999888777666555');
        $this->get('/privacidade')->assertSee('usamos o Pixel da Meta e o Google Analytics');
    }

    public function test_first_store_sends_sign_up_on_next_page_only(): void
    {
        $this->enable();
        $user = User::factory()->create();

        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('painel'));

        Livewire::test(RegisterStore::class)
            ->fillForm(['name' => 'Loja Nova', 'slug' => 'loja-nova', 'whatsapp' => '(11) 98888-7777'])
            ->call('register');

        $this->assertTrue(PlatformAnalytics::hasPending());

        $this->get('/painel/loja-nova')->assertOk()->assertSee("window.exiboTrack('sign_up'", false);
        $this->get('/painel/loja-nova')->assertOk()->assertDontSee("window.exiboTrack('sign_up'", false);
    }

    public function test_super_admin_is_not_tracked_and_settings_validate(): void
    {
        $admin = User::where('email', 'admin@exibomais.test')->firstOrFail();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(PlatformSettings::class)
            ->set('platform_meta_pixel_id', 'abc')
            ->set('platform_ga_id', 'UA-1')
            ->call('saveAnalytics')
            ->assertHasErrors(['platform_meta_pixel_id', 'platform_ga_id'])
            ->set('platform_meta_pixel_id', '999 888 777 666 555')
            ->set('platform_ga_id', 'g-plataforma1')
            ->call('saveAnalytics')
            ->assertHasNoErrors();

        $this->assertSame('999888777666555', PlatformAnalytics::pixelId());
        $this->assertSame('G-PLATAFORMA1', PlatformAnalytics::gaId());

        $this->get('/')->assertDontSee('fbevents.js');
    }
}
