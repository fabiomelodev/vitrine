<?php

namespace App\Filament\Painel\Resources\Products\Pages;

use App\Filament\Painel\Resources\Products\ProductResource;
use App\Models\Store;
use App\Support\ProductSpreadsheet;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Cadastro e atualização de produtos por planilha:
 * 1) baixar o modelo, 2) enviar a planilha e conferir, 3) confirmar a importação.
 */
class ImportProducts extends Page
{
    protected static string $resource = ProductResource::class;

    protected string $view = 'filament.painel.pages.import-products';

    protected static ?string $title = 'Importar produtos por planilha';

    protected static ?string $breadcrumb = 'Importar planilha';

    /** Estado do formulário (campo de envio da planilha). */
    public ?array $data = [];

    /** Chave do resultado da conferência no cache (a lista completa fica fora da página). */
    #[Locked]
    public ?string $token = null;

    #[Locked]
    public ?string $fileName = null;

    /** @var array{created: int, updated: int}|null */
    #[Locked]
    public ?array $result = null;

    public static function canAccess(array $parameters = []): bool
    {
        return ProductResource::canViewAny();
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                FileUpload::make('spreadsheet')
                    ->label('Planilha')
                    ->helperText('Arquivo .xlsx (Excel) ou .csv, até 5 MB.')
                    ->required()
                    ->validationMessages(['required' => 'Escolha a planilha.'])
                    // Fica só na memória da conferência: não é salvo no servidor.
                    ->storeFiles(false)
                    ->maxSize(5120)
                    ->acceptedFileTypes([
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'text/csv', 'application/csv', 'text/x-csv', 'text/plain', 'application/vnd.ms-excel',
                        // Alguns servidores identificam .xlsx como zip.
                        'application/zip', 'application/octet-stream',
                    ])
                    ->placeholder('Arraste a planilha aqui ou <span class="filepond--label-action">clique para escolher</span>'),
            ]);
    }

    public function downloadTemplate(): BinaryFileResponse
    {
        return response()->download(ProductSpreadsheet::template(), 'modelo-produtos.xlsx')->deleteFileAfterSend();
    }

    public function downloadProducts(): BinaryFileResponse
    {
        $store = $this->store();

        return response()->download(ProductSpreadsheet::export($store), 'produtos-'.$store->slug.'-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend();
    }

    /**
     * Lê a planilha enviada e mostra a conferência (nada é gravado aqui).
     */
    public function analyze(): void
    {
        $this->result = null;
        $state = $this->form->getState();
        $file = $state['spreadsheet'] ?? null;
        $file = is_array($file) ? Arr::first($file) : $file;

        if (! $file instanceof TemporaryUploadedFile) {
            $this->addError('data.spreadsheet', 'Escolha a planilha.');

            return;
        }

        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, ['xlsx', 'csv'], true)) {
            $this->addError('data.spreadsheet', 'Envie a planilha em .xlsx (Excel) ou .csv.');

            return;
        }

        try {
            $rows = ProductSpreadsheet::read($file->getRealPath(), $extension);
        } catch (RuntimeException $e) {
            $this->addError('data.spreadsheet', $e->getMessage());

            return;
        }

        if ($rows === []) {
            $this->addError('data.spreadsheet', 'Nenhum produto encontrado abaixo da linha de títulos.');

            return;
        }

        $this->fileName = $file->getClientOriginalName();
        $this->token = (string) Str::uuid();
        Cache::put($this->cacheKey(), ProductSpreadsheet::analyze($this->store(), $rows), now()->addMinutes(30));
        $this->form->fill();
    }

    public function import(): void
    {
        $analysis = $this->token ? Cache::get($this->cacheKey()) : null;

        if (! $analysis) {
            Notification::make()->title('A conferência expirou')->body('Envie a planilha de novo.')->warning()->send();
            $this->startOver();

            return;
        }

        // Confere de novo na hora de gravar (algo pode ter mudado nos últimos minutos).
        $analysis = ProductSpreadsheet::analyze($this->store(), array_map(fn ($line) => [
            'row' => $line['row'],
            'values' => static::valuesFrom($line['data']),
        ], $analysis));

        $this->result = ProductSpreadsheet::import($this->store(), $analysis);
        Cache::forget($this->cacheKey());
        $this->token = null;

        Notification::make()
            ->title('Planilha importada')
            ->body("{$this->result['created']} ".($this->result['created'] === 1 ? 'produto criado' : 'produtos criados')." e {$this->result['updated']} ".($this->result['updated'] === 1 ? 'atualizado' : 'atualizados').'.')
            ->success()
            ->send();
    }

    public function startOver(): void
    {
        if ($this->token) {
            Cache::forget($this->cacheKey());
        }

        $this->reset(['token', 'fileName', 'result']);
        $this->resetErrorBag();
        $this->form->fill();
    }

    /**
     * Volta os dados conferidos ao formato de leitura, para conferir de novo.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, string>
     */
    protected static function valuesFrom(array $d): array
    {
        return [
            'name' => (string) $d['name'],
            'price' => $d['price'] !== null ? number_format($d['price'], 2, ',', '') : '',
            'compare_at_price' => $d['compare_given'] ? ($d['compare_at_price'] !== null ? number_format($d['compare_at_price'], 2, ',', '') : '0') : '',
            'category' => (string) $d['category'],
            'colors' => implode(', ', $d['colors']),
            'sizes' => implode(', ', $d['sizes']),
            'description' => (string) $d['description'],
            'sku' => (string) $d['sku'],
            'featured' => $d['featured'] === null ? '' : ($d['featured'] ? 'sim' : 'não'),
        ];
    }

    protected function store(): Store
    {
        return Filament::getTenant();
    }

    protected function cacheKey(): string
    {
        return 'import-produtos:'.$this->store()->getKey().':'.auth()->id().':'.$this->token;
    }

    protected function getViewData(): array
    {
        $analysis = $this->token ? (Cache::get($this->cacheKey()) ?? []) : [];

        if ($this->token && $analysis === []) {
            $this->token = null;
        }

        // Erros primeiro; depois, no máximo 100 linhas para conferir.
        $lines = collect($analysis)->sortBy(fn ($l) => [$l['action'] === ProductSpreadsheet::ERROR ? 0 : 1, $l['row']])->values();

        return [
            'counts' => ProductSpreadsheet::counts($analysis),
            'lines' => $lines->take(100),
            'hidden' => max(0, $lines->count() - 100),
            'limit' => $this->store()->productLimit(),
            'productsUrl' => ProductResource::getUrl('index'),
        ];
    }
}
