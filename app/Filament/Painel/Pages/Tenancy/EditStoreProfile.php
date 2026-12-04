<?php

namespace App\Filament\Painel\Pages\Tenancy;

use App\Filament\Shared\StoreFields;
use App\Models\Store;
use App\Support\StoreAnalytics;
use App\Support\StoreTeam;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * "Configurações da loja": dados que aparecem na vitrine e na página Sobre.
 */
class EditStoreProfile extends EditTenantProfile
{
    public static function getLabel(): string
    {
        return 'Configurações da loja';
    }

    /** Só o(a) dono(a) altera os dados da loja. */
    public static function canView(Model $tenant): bool
    {
        return $tenant instanceof Store && StoreTeam::isOwner(auth()->user(), $tenant);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make()
                    ->tabs([
                        Tab::make('Loja')
                            ->schema([
                                StoreFields::name(),
                                StoreFields::slug()
                                    ->helperText('Atenção: ao mudar o endereço, o link antigo da vitrine deixa de funcionar.'),
                                FileUpload::make('logo_path')
                                    ->label('Logo')
                                    ->image()
                                    ->disk('public')
                                    ->directory(fn () => 'stores/'.Filament::getTenant()->getKey())
                                    ->maxSize(5120)
                                    ->automaticallyResizeImagesMode('contain')
                                    ->automaticallyResizeImagesToWidth('600')
                                    ->automaticallyResizeImagesToHeight('600')
                                    ->automaticallyUpscaleImagesWhenResizing(false),
                                FileUpload::make('icon_path')
                                    ->label('Ícone quadrado (opcional)')
                                    ->helperText('Aparece na aba do navegador, no ícone do celular e na prévia do link no WhatsApp e no Instagram. Use o símbolo ou as iniciais da loja, com fundo colorido. Sem ícone, usamos a logo.')
                                    ->image()
                                    ->disk('public')
                                    ->directory(fn () => 'stores/'.Filament::getTenant()->getKey())
                                    ->maxSize(5120)
                                    ->imageAspectRatio('1:1')
                                    ->automaticallyCropImagesToAspectRatio()
                                    ->imageEditor()
                                    ->imageEditorAspectRatioOptions(['1:1'])
                                    ->automaticallyResizeImagesMode('cover')
                                    ->automaticallyResizeImagesToWidth('512')
                                    ->automaticallyResizeImagesToHeight('512')
                                    ->automaticallyUpscaleImagesWhenResizing(false)
                                    ->imagePreviewHeight('120'),
                                Textarea::make('description')
                                    ->label('Sobre a loja')
                                    ->rows(4)
                                    ->maxLength(1000),
                            ]),
                        Tab::make('Contato e atendimento')
                            ->schema([
                                StoreFields::whatsapp(),
                                TextInput::make('instagram')
                                    ->label('Instagram')
                                    ->prefix('@')
                                    ->maxLength(60),
                                TextInput::make('email')
                                    ->label('E-mail')
                                    ->email(),
                                TextInput::make('opening_hours')
                                    ->label('Horário de atendimento')
                                    ->placeholder('Seg. a sex., 9h às 19h · Sáb., 9h às 14h'),
                                Section::make('Endereço')
                                    ->columns(3)
                                    ->schema([
                                        TextInput::make('address')->label('Rua e número')->columnSpan(3),
                                        TextInput::make('city')->label('Cidade')->columnSpan(2),
                                        TextInput::make('state')->label('UF')->maxLength(2),
                                    ]),
                            ]),
                        Tab::make('Políticas')
                            ->schema([
                                Textarea::make('delivery_info')
                                    ->label('Entrega')
                                    ->placeholder('Ex.: Correios, motoboy na região, retirada na loja.')
                                    ->rows(3),
                                Textarea::make('payment_info')
                                    ->label('Pagamento')
                                    ->placeholder('Ex.: Pix, cartão via link, dinheiro na retirada.')
                                    ->rows(3),
                                Textarea::make('exchange_policy')
                                    ->label('Trocas e devoluções')
                                    ->rows(5),
                            ]),
                        Tab::make('Pedidos')
                            ->schema([
                                Toggle::make('notify_new_orders')
                                    ->label('Receber aviso de pedido novo por e-mail')
                                    ->helperText('Vai para o e-mail da aba "Contato e atendimento". Se estiver vazio, para o e-mail de quem é dono(a) da loja. O aviso no sininho do painel chega sempre.'),
                                Toggle::make('weekly_summary')
                                    ->label('Receber resumo semanal por e-mail')
                                    ->helperText('Toda segunda de manhã: visitas, pedidos e vendas da semana, o produto mais pedido e as clientes para chamar de volta. Vai para o mesmo e-mail do aviso de pedido.'),
                                TextInput::make('order_prefix')
                                    ->label('Prefixo do código do pedido')
                                    ->helperText('Aparece no código enviado pelo cliente, ex.: AL-1042.')
                                    ->required()
                                    ->alpha()
                                    ->maxLength(6)
                                    ->dehydrateStateUsing(fn (?string $state) => strtoupper((string) $state)),
                                Textarea::make('order_message_template')
                                    ->label('Mensagem de abertura no WhatsApp')
                                    ->placeholder('Olá, {loja}! Sou {cliente} e quero fazer o pedido {codigo}:')
                                    ->helperText('Variáveis: {loja}, {cliente}, {codigo}. Os itens e o total entram logo abaixo.')
                                    ->rows(2),
                            ]),
                        Tab::make('Divulgação')
                            ->schema([
                                TextInput::make('meta_pixel_id')
                                    ->label('Pixel da Meta (Facebook e Instagram)')
                                    ->placeholder('Ex.: 123456789012345')
                                    ->helperText(new HtmlString('Só os números do ID do pixel. Onde achar: <strong>Gerenciador de Eventos da Meta › Fontes de dados</strong>. Com o pixel, seus anúncios ficam sabendo quem viu produtos, colocou na sacola e enviou pedido.'))
                                    ->regex(StoreAnalytics::PIXEL_PATTERN)
                                    ->validationMessages(['regex' => 'O ID do pixel tem só números (de 10 a 20 dígitos).'])
                                    ->dehydrateStateUsing(fn (?string $state) => preg_replace('/\D/', '', (string) $state) ?: null)
                                    ->maxLength(30),
                                TextInput::make('ga_measurement_id')
                                    ->label('Google Analytics 4')
                                    ->placeholder('Ex.: G-AB12CD34EF')
                                    ->helperText(new HtmlString('O ID da métrica, que começa com G-. Onde achar: <strong>Google Analytics › Administrador › Fluxos de dados</strong>.'))
                                    ->regex('/^\s*[gG]-[A-Za-z0-9]{4,20}\s*$/')
                                    ->validationMessages(['regex' => 'O ID começa com G-, ex.: G-AB12CD34EF.'])
                                    ->dehydrateStateUsing(fn (?string $state) => filled($state) ? strtoupper(trim($state)) : null)
                                    ->maxLength(30),
                                Text::make('Eventos enviados: visita, produto visto, colocou na sacola, iniciou o pedido, pedido enviado pelo WhatsApp (como compra, com o valor e o cupom) e busca. As visitas da sua equipe, logada no painel, não são enviadas. Os dois são opcionais: preencha só o que você usa.'),
                            ]),
                    ]),
            ]);
    }

    protected function getRedirectUrl(): ?string
    {
        // Se o endereço mudou, a URL atual do painel também mudou.
        return $this->tenant->wasChanged('slug') ? Filament::getUrl($this->tenant) : null;
    }
}
