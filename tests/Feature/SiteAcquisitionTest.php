<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Filament\Admin\Pages\AcquisitionReport;
use App\Filament\Admin\Resources\AcquisitionChannels\Pages\ManageAcquisitionChannels;
use App\Filament\Painel\Pages\Auth\Register;
use App\Models\AcquisitionChannel;
use App\Models\SiteVisit;
use App\Models\Store;
use App\Models\User;
use App\Support\SiteAcquisition;
use App\Support\StorefrontTracker;
use Database\Seeders\DatabaseSeeder;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Tests\TestCase;

/** Origem das visitas do site da plataforma e das contas novas (relatório "Origem dos cadastros"). */
class SiteAcquisitionTest extends TestCase
{
    use RefreshDatabase;

    protected const INSTAGRAM_APP = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Instagram 309.0.0.40.113';

    protected const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_plain_link_opened_in_instagram_counts_as_instagram(): void
    {
        $this->withHeader('User-Agent', self::INSTAGRAM_APP)
            ->get('/')
            ->assertOk()
            ->assertCookie(SiteAcquisition::COOKIE, 'instagram');

        $visit = SiteVisit::sole();
        $this->assertSame('instagram', $visit->source);
        $this->assertSame('/', $visit->landing);
    }

    public function test_link_with_origin_is_normalized(): void
    {
        $this->withHeader('User-Agent', self::BROWSER)->get('/?utm_source=Insta')->assertCookie(SiteAcquisition::COOKIE, 'instagram');
        $this->assertSame(rtrim(config('app.url'), '/').'/?utm_source=instagram', SiteAcquisition::shareUrl('instagram'));
        $this->assertSame('instagram', SiteVisit::sole()->source);

        $this->assertSame('whatsapp', StorefrontTracker::normalizeSource('zap'));
    }

    public function test_one_visit_per_person_per_day_without_bots_logged_users_or_storefronts(): void
    {
        $this->withHeader('User-Agent', self::BROWSER)->get('/');
        $this->withHeader('User-Agent', self::BROWSER)->get('/termos');
        $this->assertSame(1, SiteVisit::count(), 'Mesma pessoa no mesmo dia.');

        $this->travel(1)->days();
        $this->withHeader('User-Agent', self::BROWSER)->get('/termos');
        $this->assertSame(2, SiteVisit::count(), 'Outro dia conta de novo.');

        $this->withHeader('User-Agent', 'WhatsApp/2.23.20 A')->get('/');
        $this->withHeader('User-Agent', 'Googlebot/2.1')->get('/');
        $this->withHeader('User-Agent', self::INSTAGRAM_APP)->get('/atelierlume');
        $this->actingAs(User::where('email', 'lojista@exibomais.test')->firstOrFail())
            ->withHeader('User-Agent', self::INSTAGRAM_APP)->get('/');

        $this->assertSame(2, SiteVisit::count(), 'Robôs, vitrines das lojas e quem está logado não contam.');
    }

    public function test_first_origin_is_kept_but_a_real_origin_replaces_direct(): void
    {
        // Veio por um link do WhatsApp e depois abriu pelo Instagram: continua WhatsApp.
        $this->withCookie(SiteAcquisition::COOKIE, 'whatsapp')
            ->withHeader('User-Agent', self::INSTAGRAM_APP)
            ->get('/')
            ->assertCookieMissing(SiteAcquisition::COOKIE);

        // Entrou digitando o endereço e depois veio do Instagram: passa a ser Instagram.
        $this->withCookie(SiteAcquisition::COOKIE, 'direto')
            ->withHeader('User-Agent', self::INSTAGRAM_APP)
            ->get('/privacidade')
            ->assertCookie(SiteAcquisition::COOKIE, 'instagram');
    }

    public function test_register_page_counts_and_new_account_keeps_the_origin(): void
    {
        $this->withHeader('User-Agent', self::INSTAGRAM_APP)
            ->get('/painel/register')
            ->assertOk()
            ->assertCookie(SiteAcquisition::COOKIE, 'instagram');
        $this->assertSame('/painel/register', SiteVisit::sole()->landing);

        Filament::setCurrentPanel(Filament::getPanel('painel'));

        Livewire::withCookies([SiteAcquisition::COOKIE => 'instagram'])
            ->test(Register::class)
            ->set('data.name', 'Nova Lojista')
            ->set('data.email', 'nova@example.com')
            ->set('data.password', 'senha-segura-123')
            ->set('data.passwordConfirmation', 'senha-segura-123')
            ->set('data.terms', true)
            ->call('register')
            ->assertHasNoErrors();

        $this->assertSame('instagram', User::where('email', 'nova@example.com')->value('signup_source'));
        $this->assertSame('direto', SiteAcquisition::signupSource(Request::create('/')), 'Sem origem guardada.');
    }

    public function test_report_counts_visits_signups_stores_and_subscriptions_by_origin(): void
    {
        SiteVisit::insert([
            ['date' => today(), 'visitor' => 'a', 'source' => 'instagram', 'landing' => '/', 'created_at' => now()],
            ['date' => today(), 'visitor' => 'b', 'source' => 'instagram', 'landing' => '/', 'created_at' => now()],
            ['date' => today(), 'visitor' => 'c', 'source' => 'instagram', 'landing' => '/', 'created_at' => now()],
            ['date' => today(), 'visitor' => 'd', 'source' => 'instagram', 'landing' => '/', 'created_at' => now()],
            ['date' => today(), 'visitor' => 'e', 'source' => 'direto', 'landing' => '/', 'created_at' => now()],
            ['date' => today()->subDays(60), 'visitor' => 'f', 'source' => 'instagram', 'landing' => '/', 'created_at' => now()->subDays(60)],
        ]);

        $paying = User::factory()->create(['signup_source' => 'instagram']);
        $store = Store::create(['name' => 'Loja Paga', 'slug' => 'loja-paga', 'whatsapp' => '(11) 98888-7777']);
        $store->users()->attach($paying, ['role' => 'owner']);
        $store->forceFill(['subscription_status' => SubscriptionStatus::Active])->save();
        $store->subscriptionPayments()->create(['asaas_payment_id' => 'pay_1', 'status' => 'RECEIVED', 'value' => 49.90, 'due_date' => today(), 'paid_at' => today()]);
        User::factory()->create(['signup_source' => 'instagram']);

        $rows = AcquisitionReport::rows('30')->keyBy('name');

        $this->assertSame(4, $rows['Instagram']['visits']);
        $this->assertSame(2, $rows['Instagram']['signups']);
        $this->assertSame('50% das visitas', $rows['Instagram']['signups_pct']);
        $this->assertSame(1, $rows['Instagram']['stores']);
        $this->assertSame(1, $rows['Instagram']['paid']);
        $this->assertSame(1, $rows['Direto ou sem origem']['visits']);
        $this->assertSame('Total', AcquisitionReport::rows('30')->last()['name']);
        $this->assertSame(6, AcquisitionReport::rows('all')->keyBy('name')['Instagram']['visits'] + AcquisitionReport::rows('all')->keyBy('name')['Direto ou sem origem']['visits']);

        $this->actingAs(User::where('email', 'admin@exibomais.test')->firstOrFail())
            ->get('/admin/origem-dos-cadastros')
            ->assertOk()
            ->assertSee('Instagram')
            ->assertSee(SiteAcquisition::shareUrl('instagram'));
    }

    public function test_registered_channels_name_the_origins_and_give_the_links(): void
    {
        $this->assertSame(['facebook', 'google', 'instagram', 'tiktok', 'whatsapp', 'youtube'], AcquisitionChannel::orderBy('slug')->pluck('slug')->all());

        AcquisitionChannel::create(['name' => 'Panfleto da feira', 'slug' => 'panfleto-feira']);
        AcquisitionChannel::create(['name' => 'Parceiro antigo', 'slug' => 'parceiro', 'is_active' => false]);

        $this->withHeader('User-Agent', self::BROWSER)->get('/?utm_source=panfleto-feira');

        $rows = AcquisitionReport::rows('30')->keyBy('name');
        $this->assertSame(1, $rows['Panfleto da feira']['visits']);
        $this->assertSame('Antes do rastreio', SiteAcquisition::label(null));
        $this->assertSame('Novo-Site', str_replace(' ', '-', SiteAcquisition::label('novo-site')), 'Sem canal: nome padrão.');

        $this->actingAs(User::where('email', 'admin@exibomais.test')->firstOrFail())
            ->get('/admin/origem-dos-cadastros')
            ->assertSee('Panfleto da feira')
            ->assertSee(rtrim(config('app.url'), '/').'/?utm_source=panfleto-feira')
            ->assertDontSee('/?utm_source=parceiro');
    }

    public function test_admin_creates_a_channel_and_bad_codes_are_refused(): void
    {
        $this->actingAs(User::where('email', 'admin@exibomais.test')->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ManageAcquisitionChannels::class)->assertOk()->assertSee('Instagram');

        // "stories" já significa Instagram; "direto" é reservado; formato inválido; código repetido.
        foreach (['stories', 'direto', 'Panfleto Feira', 'instagram'] as $badCode) {
            Livewire::test(ManageAcquisitionChannels::class)
                ->callAction(CreateAction::class, ['name' => 'Teste', 'slug' => $badCode])
                ->assertHasActionErrors(['slug']);
        }

        Livewire::test(ManageAcquisitionChannels::class)
            ->callAction(CreateAction::class, ['name' => 'Panfleto da feira', 'slug' => 'panfleto-feira', 'is_active' => true])
            ->assertHasNoActionErrors();

        $this->assertSame('Panfleto da feira', AcquisitionChannel::where('slug', 'panfleto-feira')->value('name'));
    }
}
