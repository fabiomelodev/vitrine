<?php

namespace App\Filament\Painel\Pages;

use App\Models\PushSubscription;
use App\Support\PushNotifier;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Página "Notificações": ativar o push neste aparelho, ver os aparelhos inscritos
 * e enviar uma notificação de teste. Vale para o dono e para a equipe (cada um vê os seus).
 */
class PushSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?string $navigationLabel = 'Notificações';

    protected static ?string $title = 'Notificações de pedido novo';

    protected static ?string $slug = 'notificacoes';

    protected static string|UnitEnum|null $navigationGroup = 'Outros';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.painel.pages.push-settings';

    public function sendTest(): void
    {
        $user = auth()->user();
        $devices = $user->pushSubscriptions()->count();

        if (! PushNotifier::configured()) {
            Notification::make()->title('Push ainda não configurado no servidor')
                ->body('Avise o suporte da plataforma: falta instalar o pacote ou as chaves VAPID.')
                ->warning()->send();

            return;
        }

        if ($devices === 0) {
            Notification::make()->title('Nenhum aparelho ativado')
                ->body('Clique em "Ativar neste aparelho" primeiro.')
                ->warning()->send();

            return;
        }

        $notifier = app(PushNotifier::class);
        $sent = $notifier->test($user);
        $removed = $devices - $user->pushSubscriptions()->count();

        $notification = Notification::make()
            ->title($sent > 0 ? "Teste enviado para {$sent} de {$devices} ".($devices === 1 ? 'aparelho' : 'aparelhos') : 'O teste não foi entregue')
            ->body(collect([
                $sent > 0 ? 'A notificação deve aparecer em alguns segundos. Se não aparecer, confira se as notificações do navegador estão liberadas no sistema (Windows, Android ou iPhone) e se o "Não perturbe" está desligado.' : null,
                $removed > 0 ? "{$removed} ".($removed === 1 ? 'aparelho tinha cancelado a permissão e foi removido' : 'aparelhos tinham cancelado a permissão e foram removidos').'. Ative de novo nele, se quiser.' : null,
                $sent === 0 && $removed === 0 ? ($notifier->lastError() ? 'Motivo: '.$notifier->lastError() : 'O serviço de push do navegador não respondeu. Tente de novo em alguns minutos.') : null,
            ])->filter()->implode(' '));

        ($sent > 0 ? $notification->success() : $notification->danger())->persistent()->send();
    }

    public function removeDevice(int $id): void
    {
        $device = auth()->user()->pushSubscriptions()->whereKey($id)->first();

        if (! $device) {
            return;
        }

        $device->delete();
        $this->dispatch('exibo-push-removed', endpoint: $device->endpoint);

        Notification::make()->title('Aparelho removido')->body('Ele não recebe mais as notificações de pedido novo.')->success()->send();
    }

    protected function getViewData(): array
    {
        return [
            'configured' => PushNotifier::configured(),
            'devices' => auth()->user()->pushSubscriptions()->latest('updated_at')->get(),
        ];
    }
}
