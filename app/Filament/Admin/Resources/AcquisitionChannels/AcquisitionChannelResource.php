<?php

namespace App\Filament\Admin\Resources\AcquisitionChannels;

use App\Filament\Admin\Resources\AcquisitionChannels\Pages\ManageAcquisitionChannels;
use App\Models\AcquisitionChannel;
use App\Models\SiteVisit;
use App\Models\User;
use App\Support\StorefrontTracker;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Canais de divulgação da plataforma: cada um tem um link próprio (?utm_source=codigo)
 * e aparece com o nome cadastrado no relatório "Origem dos cadastros".
 */
class AcquisitionChannelResource extends Resource
{
    protected static ?string $model = AcquisitionChannel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?string $modelLabel = 'canal de divulgação';

    protected static ?string $pluralModelLabel = 'canais de divulgação';

    protected static ?string $navigationLabel = 'Canais de divulgação';

    protected static ?string $slug = 'canais-de-divulgacao';

    protected static ?int $navigationSort = 89;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('name')
                    ->label('Nome')
                    ->placeholder('Ex.: Panfleto da feira, Parceiro João, Stories')
                    ->required()->maxLength(60)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation): void {
                        if ($operation === 'create' && blank($get('slug'))) {
                            $set('slug', Str::slug(Str::limit((string) $state, 30, '')));
                        }
                    }),
                TextInput::make('slug')
                    ->label('Código no link')
                    ->prefix(rtrim((string) config('app.url'), '/').'/?utm_source=')
                    ->helperText('Letras minúsculas, números e hífen. Trocar o código depois separa os números antigos dos novos.')
                    ->required()->maxLength(30)
                    ->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')
                    ->unique(ignoreRecord: true)
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        $meaning = StorefrontTracker::normalizeSource((string) $value);

                        if ($meaning === 'direto') {
                            $fail('Este código é reservado para quem entra sem origem.');
                        } elseif ($meaning !== $value) {
                            $fail('Este código já é entendido como "'.StorefrontTracker::sourceLabel($meaning).'". Use "'.$meaning.'" ou outro código.');
                        }
                    })
                    ->validationMessages([
                        'regex' => 'Use só letras minúsculas, números e hífen (ex.: panfleto-feira).',
                        'unique' => 'Já existe um canal com este código.',
                    ]),
                Toggle::make('is_active')
                    ->label('Mostrar entre os links para divulgar')
                    ->helperText('Desligado, o canal continua sendo contado; só sai da lista de links.')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        $from = now()->subDays(29)->startOfDay();

        return $table
            ->defaultSort('name')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Canal')->weight('medium')->searchable(),
                TextColumn::make('link')->label('Link')
                    ->state(fn (AcquisitionChannel $channel): string => $channel->url())
                    ->fontFamily('mono')->size('sm')
                    ->copyable()->copyMessage('Link copiado'),
                TextColumn::make('visits')->label('Visitas (30 dias)')->numeric()
                    ->state(fn (AcquisitionChannel $channel): int => SiteVisit::query()
                        ->where('source', $channel->slug)->where('date', '>=', $from->toDateString())->count()),
                TextColumn::make('signups')->label('Cadastros (30 dias)')->numeric()
                    ->state(fn (AcquisitionChannel $channel): int => User::query()
                        ->where('signup_source', $channel->slug)->where('created_at', '>=', $from)->count()),
                ToggleColumn::make('is_active')->label('Na lista'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription('As visitas e cadastros deste canal continuam no relatório, só que com o código no lugar do nome.'),
            ])
            ->emptyStateHeading('Nenhum canal cadastrado')
            ->emptyStateDescription('Cadastre um canal para ter um link próprio e saber quantas visitas e cadastros vieram dele.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAcquisitionChannels::route('/'),
        ];
    }

    /** Usado no relatório: links prontos dos canais ligados. */
    public static function shareLinks(): array
    {
        return AcquisitionChannel::query()->where('is_active', true)->orderBy('name')->get()
            ->mapWithKeys(fn (AcquisitionChannel $channel): array => [$channel->name => $channel->url()])
            ->all();
    }
}
