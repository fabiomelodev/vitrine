<?php

namespace App\Filament\Admin\Resources\Testimonials;

use App\Filament\Admin\Resources\Testimonials\Pages\ManageTestimonials;
use App\Models\Testimonial;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

/**
 * Depoimentos de lojistas exibidos na página inicial.
 */
class TestimonialResource extends Resource
{
    protected static ?string $model = Testimonial::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    protected static ?string $modelLabel = 'depoimento';

    protected static ?string $pluralModelLabel = 'depoimentos';

    protected static ?string $slug = 'depoimentos';

    protected static ?int $navigationSort = 90;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->label('Nome da pessoa')->required()->maxLength(80),
                TextInput::make('store_name')->label('Loja')->maxLength(80),
                TextInput::make('city')->label('Cidade')->placeholder('Ex.: Mogi das Cruzes/SP')->maxLength(80),
                TextInput::make('store_url')
                    ->label('Link da vitrine (opcional)')
                    ->helperText('Se preencher, o nome da loja vira link.')
                    ->url()->maxLength(255),
                Textarea::make('text')
                    ->label('Depoimento')
                    ->helperText('Use as palavras do lojista. Até 400 caracteres funciona melhor.')
                    ->required()->rows(4)->maxLength(600)->columnSpanFull(),
                FileUpload::make('photo_path')
                    ->label('Foto (opcional)')
                    ->helperText('Quadrada, do rosto ou da logo da loja. Sem foto, aparecem as iniciais.')
                    ->image()
                    ->avatar()
                    ->disk('public')
                    ->directory('testimonials')
                    ->maxSize(2048)
                    ->automaticallyResizeImagesMode('cover')
                    ->automaticallyResizeImagesToWidth('240')
                    ->automaticallyResizeImagesToHeight('240'),
                TextInput::make('sort')
                    ->label('Ordem')
                    ->helperText('Menor aparece primeiro.')
                    ->numeric()->minValue(0)->default(0),
                Toggle::make('is_published')
                    ->label('Mostrar na página inicial')
                    ->helperText('Aparecem no máximo '.Testimonial::ON_HOME.'.')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                ImageColumn::make('photo_path')->label('')->disk('public')->circular()->imageSize(40),
                TextColumn::make('name')->label('Nome')->description(fn (Testimonial $t) => $t->subtitle() ?: null)->searchable(),
                TextColumn::make('text')->label('Depoimento')->limit(80)->wrap(),
                ToggleColumn::make('is_published')->label('Na página'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateHeading('Nenhum depoimento ainda')
            ->emptyStateDescription('Peça aos seus primeiros lojistas uma frase sobre como a vitrine ajudou. A seção só aparece no site quando houver pelo menos um depoimento publicado.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTestimonials::route('/'),
        ];
    }
}
