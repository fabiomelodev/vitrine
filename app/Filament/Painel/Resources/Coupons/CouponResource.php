<?php

namespace App\Filament\Painel\Resources\Coupons;

use App\Filament\Painel\Resources\Coupons\Pages\ManageCoupons;
use App\Models\Coupon;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/**
 * Cupons de desconto da loja: a cliente digita na sacola ou abre o link com o cupom.
 */
class CouponResource extends Resource
{
    protected static ?string $model = Coupon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?string $modelLabel = 'cupom';

    protected static ?string $pluralModelLabel = 'cupons';

    protected static ?string $slug = 'cupons';

    protected static string|UnitEnum|null $navigationGroup = 'Produtos e Mídias';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('code')
                    ->label('Código')
                    ->helperText('O que a cliente digita na sacola. Só letras e números, ex.: VERAO10.')
                    ->required()
                    ->maxLength(30)
                    ->regex('/^[A-Za-z0-9_-]+$/')
                    ->extraInputAttributes(['style' => 'text-transform: uppercase'])
                    ->dehydrateStateUsing(fn (?string $state) => Coupon::normalize((string) $state))
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule) => $rule->where('store_id', Filament::getTenant()->getKey()),
                    )
                    ->validationMessages([
                        'regex' => 'Use só letras, números, - ou _ (sem espaços e acentos).',
                        'unique' => 'Já existe um cupom com esse código.',
                    ]),
                ToggleButtons::make('type')
                    ->label('Tipo de desconto')
                    ->options([Coupon::PERCENT => 'Porcentagem (%)', Coupon::FIXED => 'Valor fixo (R$)'])
                    ->default(Coupon::PERCENT)
                    ->inline()
                    ->required()
                    ->live(),
                TextInput::make('value')
                    ->label(fn (Get $get) => $get('type') === Coupon::FIXED ? 'Valor do desconto' : 'Porcentagem de desconto')
                    ->required()
                    ->numeric()
                    ->minValue(0.01)
                    ->maxValue(fn (Get $get) => $get('type') === Coupon::FIXED ? 100000 : 100)
                    ->prefix(fn (Get $get) => $get('type') === Coupon::FIXED ? 'R$' : null)
                    ->suffix(fn (Get $get) => $get('type') === Coupon::FIXED ? null : '%')
                    ->step(0.01),
                TextInput::make('min_subtotal')
                    ->label('Pedido mínimo (opcional)')
                    ->helperText('O cupom só vale a partir desse valor em peças.')
                    ->numeric()
                    ->minValue(0)
                    ->prefix('R$')
                    ->step(0.01),
                TextInput::make('max_uses')
                    ->label('Limite de usos (opcional)')
                    ->helperText('Vazio = sem limite. Conta cada pedido enviado com o cupom.')
                    ->numeric()
                    ->integer()
                    ->minValue(1),
                Toggle::make('is_active')
                    ->label('Ativo')
                    ->default(true)
                    ->inline(false),
                DatePicker::make('starts_at')
                    ->label('Vale a partir de (opcional)')
                    ->native(false)
                    ->displayFormat('d/m/Y'),
                DatePicker::make('ends_at')
                    ->label('Vale até (opcional)')
                    ->helperText('Inclui o dia escolhido.')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->afterOrEqual('starts_at'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')
                    ->label('Cupom')
                    ->weight('bold')
                    ->searchable()
                    ->description(fn (Coupon $record) => $record->label()),
                TextColumn::make('uses')
                    ->label('Usos')
                    ->formatStateUsing(fn (Coupon $record) => $record->uses.($record->max_uses ? ' de '.$record->max_uses : '')),
                TextColumn::make('ends_at')
                    ->label('Validade')
                    ->state(fn (Coupon $record) => match (true) {
                        $record->starts_at && $record->ends_at => $record->starts_at->format('d/m').' a '.$record->ends_at->format('d/m/Y'),
                        (bool) $record->ends_at => 'Até '.$record->ends_at->format('d/m/Y'),
                        (bool) $record->starts_at => 'A partir de '.$record->starts_at->format('d/m/Y'),
                        default => 'Sem prazo',
                    }),
                TextColumn::make('status')
                    ->label('Situação')
                    ->badge()
                    ->state(fn (Coupon $record) => static::status($record)[0])
                    ->color(fn (Coupon $record) => static::status($record)[1]),
                TextColumn::make('link')
                    ->label('Link com cupom')
                    ->state('Copiar link')
                    ->icon('heroicon-o-link')
                    ->color('primary')
                    ->copyable()
                    ->copyableState(fn (Coupon $record) => $record->shareUrl())
                    ->copyMessage('Link copiado! Cole na bio, nos stories ou no WhatsApp.'),
                ToggleColumn::make('is_active')->label('Ativo'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription('Os pedidos que já usaram o cupom continuam mostrando o código e o desconto.'),
            ])
            ->emptyStateHeading('Nenhum cupom ainda')
            ->emptyStateDescription('Crie um cupom, como VERAO10, para divulgar no Instagram. A cliente digita na sacola ou abre o link com o cupom já aplicado.');
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function status(Coupon $coupon): array
    {
        $today = now()->startOfDay();

        return match (true) {
            ! $coupon->is_active => ['Desativado', 'gray'],
            $coupon->ends_at && $coupon->ends_at->lt($today) => ['Expirado', 'danger'],
            $coupon->max_uses !== null && $coupon->uses >= $coupon->max_uses => ['Esgotado', 'warning'],
            $coupon->starts_at && $coupon->starts_at->gt($today) => ['Agendado', 'info'],
            default => ['Valendo', 'success'],
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCoupons::route('/'),
        ];
    }
}
