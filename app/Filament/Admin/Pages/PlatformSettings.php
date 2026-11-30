<?php

namespace App\Filament\Admin\Pages;

use App\Models\Setting;
use App\Support\Document;
use App\Support\Platform;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Configurações da plataforma (super admin): logo e dados da empresa, todos opcionais.
 */
class PlatformSettings extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Configurações';

    protected static ?string $title = 'Configurações da plataforma';

    protected static ?string $slug = 'configuracoes';

    protected static ?int $navigationSort = 100;

    protected string $view = 'filament.admin.pages.platform-settings';

    public string $company_name = '';

    public string $company_document = '';

    /** Logo escolhida no formulário, antes de salvar. */
    public ?TemporaryUploadedFile $logo = null;

    public function mount(): void
    {
        $this->company_name = (string) Setting::get('company_name', '');
        $this->company_document = (string) Setting::get('company_document', '');
    }

    public function save(): void
    {
        $this->validate([
            'company_name' => ['nullable', 'string', 'max:150'],
            'company_document' => ['nullable', 'string', 'max:20'],
        ]);

        $cnpj = Document::digits($this->company_document);

        if ($cnpj !== '' && (strlen($cnpj) !== 14 || ! Document::isValid($cnpj))) {
            throw ValidationException::withMessages(['company_document' => 'CNPJ inválido.']);
        }

        Setting::set('company_name', $this->company_name);
        Setting::set('company_document', $cnpj ?: null);

        $this->company_document = $cnpj;

        Notification::make()->title('Configurações salvas')->success()->send();
    }

    public function saveLogo(): void
    {
        $this->validate([
            // SVG fica de fora: pode carregar scripts quando aberto direto no navegador.
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
        ], [
            'logo.required' => 'Escolha uma imagem.',
            'logo.image' => 'Envie uma imagem PNG, JPG ou WebP.',
            'logo.mimes' => 'Envie uma imagem PNG, JPG ou WebP.',
            'logo.max' => 'A imagem pode ter no máximo 1 MB.',
        ]);

        $old = Platform::logoPath();
        $path = $this->logo->store('platform', 'public');

        Setting::set('platform_logo', $path);

        if ($old && $old !== $path) {
            Storage::disk('public')->delete($old);
        }

        $this->logo = null;

        Notification::make()->title('Logo atualizada')->body('Ela já aparece nos painéis e no site.')->success()->send();
    }

    public function removeLogo(): void
    {
        if ($old = Platform::logoPath()) {
            Storage::disk('public')->delete($old);
        }

        Setting::set('platform_logo', null);
        $this->logo = null;

        Notification::make()->title('Logo removida')->body('Os painéis e o site voltam a mostrar o nome '.Platform::name().'.')->success()->send();
    }

    protected function getViewData(): array
    {
        return [
            'logoUrl' => Platform::logoUrl(),
            'platformName' => Platform::name(),
        ];
    }
}
