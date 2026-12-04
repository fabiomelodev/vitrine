<?php

namespace App\Filament\Painel\Pages\Tenancy;

use App\Enums\StoreRole;
use App\Filament\Shared\StoreFields;
use App\Models\Store;
use App\Support\PlatformAnalytics;
use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * Primeira tela do lojista depois de criar a conta: cadastrar a loja.
 */
class RegisterStore extends RegisterTenant
{
    public static function getLabel(): string
    {
        return 'Criar minha loja';
    }

    /**
     * Uma conta, uma loja: a tela de criar loja só existe para quem ainda não está em nenhuma
     * (o botão some do menu do topo e o endereço direto dá "não encontrado").
     */
    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && ! $user->stores()->exists();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                StoreFields::name(),
                StoreFields::slug(),
                StoreFields::whatsapp(),
            ]);
    }

    protected function handleRegistration(array $data): Model
    {
        $store = Store::create($data);

        $store->users()->attach(auth()->user(), ['role' => StoreRole::Owner->value]);

        // Conversão dos anúncios da plataforma: lojista novo criou a loja (vai na próxima página).
        PlatformAnalytics::queue('sign_up', ['method' => 'painel']);

        return $store;
    }
}
