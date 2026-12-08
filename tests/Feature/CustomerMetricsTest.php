<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Painel\Pages\Metrics;
use App\Models\Order;
use App\Models\Store;
use App\Notifications\WeeklySummaryNotice;
use App\Support\CustomerMetrics;
use App\Support\StoreMetrics;
use App\Support\WeeklySummary;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerMetricsTest extends TestCase
{
    use RefreshDatabase;

    protected Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->store = Store::where('slug', 'atelierlume')->firstOrFail();
        $this->store->orders()->delete();
        Store::query()->whereKeyNot($this->store->getKey())->update(['weekly_summary' => false]); // só a loja do teste recebe o resumo
        $this->store->forceFill(['email' => 'loja@example.com', 'weekly_summary' => true, 'weekly_summary_sent_at' => null])->save();
    }

    protected function order(string $name, string $phone, OrderStatus $status, float $total, string $when): Order
    {
        $this->travelTo(CarbonImmutable::parse($when));

        $order = $this->store->orders()->create([
            'customer_name' => $name,
            'customer_phone' => $phone,
            'status' => $status,
            'subtotal' => $total,
            'total' => $total,
        ]);

        $this->travelBack();

        return $order;
    }

    public function test_new_returning_and_top_customers(): void
    {
        // Ana: cliente antiga que voltou. Bia: nova (mesmo número com e sem 55). Carla: só pedido antigo.
        $this->order('Ana Souza', '11911111111', OrderStatus::Confirmed, 100, '-50 days');
        $this->order('Ana Souza', '11911111111', OrderStatus::Confirmed, 300, '-5 days');
        $this->order('Bia Lima', '11922222222', OrderStatus::New, 80, '-10 days');
        $this->order('Bia Lima', '5511922222222', OrderStatus::Confirmed, 120, '-3 days');
        $this->order('Carla', '11933333333', OrderStatus::Confirmed, 50, '-45 days');

        $metrics = new CustomerMetrics($this->store);
        [$from, $to] = StoreMetrics::range('30');

        $summary = $metrics->summary($from, $to);
        $this->assertSame(2, $summary['customers']);
        $this->assertSame(1, $summary['new']);
        $this->assertSame(1, $summary['returning']);
        $this->assertEquals(66.7, $summary['repeat_rate']); // Ana e Bia de 3 clientes

        $top = $metrics->topCustomers($from, $to);
        $this->assertSame(['Ana Souza', 'Bia Lima'], array_column($top, 'name'));
        $this->assertEquals(300, $top[0]['sold_total']);
        $this->assertSame(2, $top[1]['orders']);
    }

    public function test_lapsed_customers_with_ready_message(): void
    {
        $this->order('Daniela Costa', '11944444444', OrderStatus::Confirmed, 500, '-90 days');
        $this->order('Eva', '11955555555', OrderStatus::Confirmed, 90, '-70 days');
        $this->order('Fernanda', '11966666666', OrderStatus::Canceled, 200, '-90 days'); // nunca comprou
        $this->order('Gabi', '11977777777', OrderStatus::Confirmed, 200, '-400 days'); // antiga demais
        $this->order('Helena', '11988888888', OrderStatus::Confirmed, 200, '-20 days'); // ativa

        $lapsed = (new CustomerMetrics($this->store))->lapsed();

        $this->assertSame(2, $lapsed['count']);
        $this->assertSame(['Daniela Costa', 'Eva'], array_column($lapsed['items'], 'name'));
        $this->assertStringStartsWith('https://wa.me/5511944444444?text=', $lapsed['items'][0]['whatsapp_url']);

        $message = rawurldecode(explode('?text=', $lapsed['items'][0]['whatsapp_url'])[1]);
        $this->assertStringContainsString('Oi, Daniela!', $message);
        $this->assertStringContainsString($this->store->name, $message);
        $this->assertStringContainsString($this->store->publicUrl(), $message);
    }

    public function test_customers_tab_renders(): void
    {
        $this->order('Ana Souza', '11911111111', OrderStatus::Confirmed, 100, '-80 days');

        $owner = $this->store->users()->wherePivot('role', 'owner')->firstOrFail();
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('painel'));
        Filament::setTenant($this->store);

        Livewire::test(Metrics::class)
            ->call('setTab', 'clientes')
            ->assertSee('Quem mais compra')
            ->assertSee('Clientes sumidas')
            ->assertSee('Ana Souza')
            ->assertSee('Chamar no WhatsApp');
    }

    public function test_weekly_summary_is_sent_once_per_week(): void
    {
        Notification::fake();

        $this->order('Ana Souza', '11911111111', OrderStatus::Confirmed, 150, '-2 days');

        $this->assertSame(1, WeeklySummary::sendAll());
        $this->assertSame(0, WeeklySummary::sendAll()); // mesma semana: não repete

        $sent = Notification::sent(new AnonymousNotifiable, WeeklySummaryNotice::class);
        $this->assertCount(1, $sent);
        $this->assertSame(1, $sent->first()->data['orders']);

        $mail = $sent->first()->toMail(new AnonymousNotifiable);
        $this->assertStringContainsString($this->store->name, $mail->subject);
        $this->assertStringEndsWith('/metricas', $mail->actionUrl);
    }

    public function test_weekly_summary_respects_opt_out_and_quiet_weeks(): void
    {
        Notification::fake();

        // Semana sem visitas nem pedidos: não envia.
        $this->assertSame(0, WeeklySummary::sendAll());

        $this->order('Ana Souza', '11911111111', OrderStatus::New, 150, '-1 day');
        $this->store->forceFill(['weekly_summary' => false])->save();

        $this->assertSame(0, WeeklySummary::sendAll());
        Notification::assertNothingSent();
    }
}
