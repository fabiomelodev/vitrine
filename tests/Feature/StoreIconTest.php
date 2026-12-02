<?php

namespace Tests\Feature;

use App\Models\Store;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoreIconTest extends TestCase
{
    use RefreshDatabase;

    protected Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->store = Store::where('slug', 'atelierlume')->firstOrFail();
    }

    public function test_square_icon_is_used_for_favicon_and_share_image(): void
    {
        $this->store->forceFill(['logo_path' => 'stores/1/logo.png', 'icon_path' => 'stores/1/icone.png'])->save();
        $icon = Storage::disk('public')->url('stores/1/icone.png');

        $this->get('/atelierlume')
            ->assertOk()
            ->assertSee('<link rel="icon" href="'.$icon.'">', false)
            ->assertSee('<link rel="apple-touch-icon" href="'.$icon.'">', false)
            ->assertSee('<meta property="og:image" content="'.url($icon).'">', false);
    }

    public function test_without_icon_falls_back_to_logo(): void
    {
        $this->store->forceFill(['logo_path' => 'stores/1/logo.png', 'icon_path' => null])->save();
        $logo = Storage::disk('public')->url('stores/1/logo.png');

        $this->assertSame('stores/1/logo.png', $this->store->fresh()->iconPath());
        $this->get('/atelierlume')->assertSee('<link rel="icon" href="'.$logo.'">', false);
    }
}
