<?php

namespace App\Livewire\Painel;

use App\Models\Order;
use App\Models\Store;
use App\Support\Format;
use App\Support\Platform;
use App\Support\PushNotifier;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Alerta de pedido novo no painel do lojista: confere a cada 15 segundos,
 * toca um som e mostra um aviso na tela. Fica na barra do topo, ao lado do usuário.
 */
class NewOrderAlert extends Component
{
    public const POLL_SECONDS = 15;

    #[Locked]
    public ?int $storeId = null;

    #[Locked]
    public int $lastOrderId = 0;

    public function mount(): void
    {
        $store = Filament::getTenant();

        if (! $store instanceof Store) {
            return;
        }

        $this->storeId = $store->getKey();
        // Só avisa o que chegar depois de abrir a página.
        $this->lastOrderId = (int) Order::query()->where('store_id', $this->storeId)->max('id');
    }

    public function check(): void
    {
        if (! $this->storeId) {
            return;
        }

        $store = Store::find($this->storeId);

        if (! $store || ! auth()->user()?->canAccessTenant($store)) {
            $this->storeId = null;

            return;
        }

        $new = Order::query()->where('store_id', $store->getKey())->where('id', '>', $this->lastOrderId);
        $count = (clone $new)->count();

        if ($count === 0) {
            return;
        }

        /** @var Order $latest */
        $latest = (clone $new)->latest('id')->first();
        $this->lastOrderId = $latest->getKey();

        $title = $count === 1 ? "Novo pedido #{$latest->code}" : "{$count} pedidos novos";
        $body = $count === 1
            ? $latest->customer_name.' · '.Format::money($latest->total)
            : 'O último é de '.$latest->customer_name.' · '.Format::money($latest->total);

        $url = $count === 1
            ? url("painel/{$store->slug}/orders/{$latest->getKey()}")
            : url("painel/{$store->slug}/orders");

        Notification::make()
            ->title($title)
            ->body($body)
            ->icon('heroicon-o-shopping-bag')
            ->success()
            ->duration(20000)
            ->actions([
                Action::make('ver')->label($count === 1 ? 'Ver pedido' : 'Ver pedidos')->url($url),
            ])
            ->send();

        // O navegador usa estes dados para o som e para a notificação do sistema (canto da tela).
        $this->dispatch('exibo-new-order',
            count: $count,
            title: $title,
            body: $body.' · '.$store->name,
            url: $url,
            icon: $this->iconUrl($store),
            tag: 'pedido-'.$store->getKey().'-'.$latest->getKey(),
        );
    }

    /** Ícone (ou logo) da loja; sem nenhum, a logo da plataforma. */
    protected function iconUrl(Store $store): ?string
    {
        if ($store->iconPath()) {
            return Storage::disk('public')->url($store->iconPath());
        }

        return Platform::logoUrl();
    }

    /**
     * O navegador ativou o push: guarda a inscrição deste aparelho para quem está logado.
     *
     * @param  array<string, mixed>  $subscription
     */
    public function subscribePush(array $subscription, ?string $device = null, bool $test = false): bool
    {
        $user = auth()->user();

        if (! $user || ! PushNotifier::configured() || ! PushNotifier::subscribe($user, $subscription, $device)) {
            return false;
        }

        if ($test) {
            app(PushNotifier::class)->test($user);
        }

        return true;
    }

    public function unsubscribePush(string $endpoint): void
    {
        $sub = auth()->user()?->pushSubscriptions()->where('endpoint_hash', \App\Models\PushSubscription::hashEndpoint($endpoint))->first();
        $sub?->delete();
    }

    public function render(): View
    {
        return view('livewire.painel.new-order-alert', [
            'vapidKey' => PushNotifier::publicKey(),
        ]);
    }
}
