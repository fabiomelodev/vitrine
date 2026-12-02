<?php

namespace App\Filament\Admin\Resources\Faqs;

use App\Filament\Admin\Resources\Faqs\Pages\ManageFaqs;
use App\Models\Faq;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

/**
 * Perguntas frequentes da página inicial.
 */
class FaqResource extends Resource
{
    protected static ?string $model = Faq::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static ?string $modelLabel = 'pergunta frequente';

    protected static ?string $pluralModelLabel = 'perguntas frequentes';

    protected static ?string $navigationLabel = 'Perguntas frequentes';

    protected static ?string $slug = 'perguntas-frequentes';

    protected static ?int $navigationSort = 91;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('question')->label('Pergunta')->required()->maxLength(255),
                Textarea::make('answer')
                    ->label('Resposta')
                    ->helperText('Texto simples. Para pular linha, use Enter.')
                    ->required()->rows(5)->maxLength(2000),
                Toggle::make('is_published')->label('Mostrar na página inicial')->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->paginated(false)
            ->columns([
                TextColumn::make('question')->label('Pergunta')->weight('medium')->wrap()->searchable()
                    ->description(fn (Faq $faq) => str($faq->answer)->limit(110)->toString()),
                ToggleColumn::make('is_published')->label('No site'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('Nenhuma pergunta cadastrada')
            ->emptyStateDescription('Para preencher com as perguntas sugeridas, rode: php artisan db:seed --class=FaqSeeder');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageFaqs::route('/'),
        ];
    }
}
