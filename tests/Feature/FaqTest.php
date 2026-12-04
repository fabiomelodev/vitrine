<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\Faqs\Pages\ManageFaqs;
use App\Models\Faq;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\FaqSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FaqTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_seeder_fills_at_least_ten_questions_and_never_duplicates_or_overwrites(): void
    {
        $total = Faq::count();
        $this->assertGreaterThanOrEqual(10, $total);

        $faq = Faq::where('question', 'Preciso de CNPJ?')->firstOrFail();
        $faq->update(['answer' => 'Resposta editada no admin.']);

        $this->seed(FaqSeeder::class);

        $this->assertSame($total, Faq::count());
        $this->assertSame('Resposta editada no admin.', $faq->fresh()->answer);
    }

    public function test_home_shows_published_questions_in_order(): void
    {
        Faq::query()->update(['is_published' => false]);
        Faq::create(['question' => 'Segunda pergunta?', 'answer' => "Linha 1\nLinha 2", 'sort' => 2]);
        Faq::create(['question' => 'Primeira pergunta?', 'answer' => 'Resposta.', 'sort' => 1]);

        $this->get('/')
            ->assertOk()
            ->assertSeeInOrder(['Primeira pergunta?', 'Segunda pergunta?'])
            ->assertSee('Linha 1<br />', false)
            ->assertSee('"@type":"FAQPage"', false)
            ->assertDontSee('Preciso de CNPJ?');

        Faq::query()->delete();
        $this->get('/')->assertOk()->assertDontSee('id="duvidas"', false);
    }

    public function test_admin_page_renders(): void
    {
        $this->actingAs(User::where('email', 'admin@exibomais.test')->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get('/admin/perguntas-frequentes')->assertOk();
        Livewire::test(ManageFaqs::class)->assertSee('Tem taxa por venda?');
    }
}
