<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ServerChecks;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ServerChecksTest extends TestCase
{
    use RefreshDatabase;

    protected function check(string $key): array
    {
        return collect(ServerChecks::run())->firstWhere('key', $key);
    }

    public function test_scheduler_heartbeat_is_written_by_schedule_run(): void
    {
        $this->assertSame(ServerChecks::PROBLEM, $this->check('scheduler')['status']);

        $this->travelTo(Carbon::parse('2026-12-01 13:17:00'));
        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertNotNull(Cache::get(ServerChecks::HEARTBEAT_KEY));
        $this->assertSame(ServerChecks::OK, $this->check('scheduler')['status']);

        $this->travel(30)->minutes();
        $this->assertSame(ServerChecks::PROBLEM, $this->check('scheduler')['status'], 'Cron parado há mais de 10 minutos.');
    }

    public function test_production_requirements(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        config([
            'app.name' => 'Laravel',
            'app.debug' => true,
            'app.url' => 'http://exibomais.com.br',
            'mail.default' => 'log',
            'services.asaas.key' => 'chave',
            'services.asaas.webhook_token' => 'token',
            'services.asaas.url' => 'https://api-sandbox.asaas.com/v3',
        ]);

        foreach (['app_name', 'environment', 'https', 'mail', 'asaas'] as $key) {
            $this->assertSame(ServerChecks::PROBLEM, $this->check($key)['status'], $key);
            $this->assertNotNull($this->check($key)['fix'], $key);
        }

        config([
            'app.name' => 'ExiboMais',
            'app.debug' => false,
            'app.url' => 'https://exibomais.com.br',
            'mail.default' => 'smtp',
            'mail.from.address' => 'nao-responda@exibomais.com.br',
            'services.asaas.url' => 'https://api.asaas.com/v3',
        ]);

        foreach (['app_name', 'environment', 'https', 'mail', 'asaas'] as $key) {
            $this->assertSame(ServerChecks::OK, $this->check($key)['status'], $key);
        }

        config(['mail.from.address' => 'contato@gmail.com']);
        $this->assertSame(ServerChecks::WARNING, $this->check('mail')['status'], 'Remetente fora do domínio.');
    }

    public function test_cron_line_points_to_this_project(): void
    {
        $this->assertStringContainsString('cd '.base_path().' && ', ServerChecks::cronLine());
        $this->assertStringContainsString('artisan schedule:run', ServerChecks::cronLine());
    }

    public function test_status_page_and_command(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@exibomais.test')->firstOrFail();
        $owner = User::where('email', 'lojista@exibomais.test')->firstOrFail();

        $this->actingAs($admin)->get('/admin/status-do-servidor')
            ->assertOk()
            ->assertSee('Agendador (cron)')
            ->assertSee('artisan schedule:run');

        $this->actingAs($owner)->get('/admin/status-do-servidor')->assertForbidden();

        $this->artisan('servidor:verificar')->expectsOutputToContain('Linha do cron');
    }
}
