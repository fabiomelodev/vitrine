<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_company_data_is_optional_on_site_pages(): void
    {
        $this->get('/')->assertOk()->assertDontSee('· CNPJ')->assertDontSee('[RAZÃO SOCIAL]');
        $this->get('/termos')->assertOk()->assertSee('plataforma de catálogo online')->assertDontSee('com sede');
    }

    public function test_legal_pages_have_no_placeholders_when_empty(): void
    {
        foreach (['/termos', '/privacidade'] as $page) {
            $this->get($page)
                ->assertOk()
                ->assertDontSee('[DATA]')
                ->assertDontSee('[E-MAIL')
                ->assertDontSee('[PROVEDOR')
                ->assertDontSee('[NOME DO ENCARREGADO]')
                ->assertDontSee('[CIDADE')
                ->assertSee('Modelo inicial');
        }

        $this->get('/privacidade')
            ->assertSee('pelos nossos canais de atendimento')
            ->assertSee('servidores de hospedagem contratados');
    }

    public function test_legal_data_appears_when_filled(): void
    {
        Setting::set('support_email', 'suporte@exibomais.com.br');
        Setting::set('hosting_provider', 'Hostinger');
        Setting::set('dpo_name', 'Fabio Melo');
        Setting::set('legal_updated_at', '2026-12-01');

        $this->get('/termos')
            ->assertSee('Última atualização: 01/12/2026')
            ->assertSee('mailto:suporte@exibomais.com.br', false)
            ->assertDontSee('Modelo inicial');

        $this->get('/privacidade')
            ->assertSee('servidores de Hostinger')
            ->assertSee('Fabio Melo, que pode ser contatado')
            ->assertSee('mailto:suporte@exibomais.com.br', false) // e-mail do encarregado vazio: usa o de suporte
            ->assertDontSee('Modelo inicial');
    }

    public function test_admin_saves_legal_data(): void
    {
        $admin = User::where('email', 'admin@exibomais.test')->firstOrFail();
        $this->actingAs($admin);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        \Livewire\Livewire::test(\App\Filament\Admin\Pages\PlatformSettings::class)
            ->set('support_email', 'email-invalido')
            ->call('saveLegal')
            ->assertHasErrors('support_email')
            ->set('support_email', 'suporte@exibomais.com.br')
            ->set('dpo_name', 'Fabio Melo')
            ->set('legal_updated_at', '2026-12-01')
            ->call('saveLegal')
            ->assertHasNoErrors();

        $this->assertSame('suporte@exibomais.com.br', Setting::get('support_email'));
        $this->assertSame('2026-12-01', Setting::get('legal_updated_at'));
        $this->assertNull(Setting::get('hosting_provider'));
    }

    public function test_company_data_appears_when_filled(): void
    {
        Setting::set('company_name', 'ExiboMais Tecnologia Ltda.');
        Setting::set('company_document', '11222333000181');

        $this->get('/')->assertSee('ExiboMais Tecnologia Ltda. · CNPJ 11.222.333/0001-81');
        $this->get('/termos')->assertSee('operada por ExiboMais Tecnologia Ltda., CNPJ 11.222.333/0001-81');
        $this->get('/privacidade')->assertSee('(ExiboMais Tecnologia Ltda., CNPJ 11.222.333/0001-81)');
    }

    public function test_only_company_name_without_cnpj(): void
    {
        Setting::set('company_name', 'Empresa Exemplo');

        $this->get('/')->assertSee('Empresa Exemplo')->assertDontSee('· CNPJ');
    }

    public function test_settings_page_is_only_for_super_admin(): void
    {
        $admin = User::where('email', 'admin@exibomais.test')->firstOrFail();
        $owner = User::where('email', 'lojista@exibomais.test')->firstOrFail();

        $this->actingAs($admin)->get('/admin/configuracoes')->assertOk()->assertSee('Razão social');
        $this->actingAs($owner)->get('/admin/configuracoes')->assertForbidden();
    }
}
