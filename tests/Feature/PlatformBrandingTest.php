<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\PlatformSettings;
use App\Models\Setting;
use App\Models\User;
use App\Support\Platform;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PlatformBrandingTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        config(['app.name' => 'ExiboMais']);
        Storage::fake('public');

        $this->admin = User::where('email', 'admin@exibomais.test')->firstOrFail();
    }

    public function test_without_logo_the_app_name_is_shown(): void
    {
        $this->get('/')->assertOk()->assertSee('ExiboMais')->assertDontSee('Provador');
        $this->get('/termos')->assertOk()->assertSee('O ExiboMais é uma plataforma');
        $this->get('/atelierlume')->assertOk()->assertSee('Catálogo criado com', false)->assertSee('ExiboMais');

        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('ExiboMais');
        $this->assertNull(Platform::logoUrl());
        $this->get('/')->assertDontSee('rel="icon"', false);
    }

    public function test_admin_uploads_and_removes_the_logo(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(PlatformSettings::class)
            ->set('logo', UploadedFile::fake()->image('logo.png', 400, 100))
            ->call('saveLogo')
            ->assertHasNoErrors();

        $path = Setting::get('platform_logo');
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);

        $url = Platform::logoUrl();
        $this->get('/')->assertSee('src="'.$url.'"', false)->assertSee('class="brand-logo"', false);
        $this->get('/admin')->assertSee($url, false);

        // Favicon da plataforma só no site; a vitrine continua sem ele (usa a logo da loja, quando houver).
        $this->get('/')->assertSee('<link rel="icon" href="'.$url.'">', false);
        $this->get('/atelierlume')->assertDontSee('<link rel="icon" href="'.$url.'">', false);

        Livewire::test(PlatformSettings::class)->call('removeLogo');

        Storage::disk('public')->assertMissing($path);
        $this->assertNull(Platform::logoUrl());
    }

    public function test_logo_must_be_a_small_bitmap_image(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(PlatformSettings::class)
            ->set('logo', UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml'))
            ->call('saveLogo')
            ->assertHasErrors('logo');

        Livewire::test(PlatformSettings::class)
            ->set('logo', UploadedFile::fake()->image('grande.png')->size(3000))
            ->call('saveLogo')
            ->assertHasErrors('logo');

        $this->assertNull(Setting::get('platform_logo'));
    }

    public function test_settings_page_is_only_for_super_admin(): void
    {
        $owner = User::where('email', 'lojista@exibomais.test')->firstOrFail();

        $this->actingAs($owner)->get('/admin/configuracoes')->assertForbidden();
    }
}
