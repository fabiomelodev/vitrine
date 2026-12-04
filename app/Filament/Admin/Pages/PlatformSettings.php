<?php

namespace App\Filament\Admin\Pages;

use App\Models\Setting;
use App\Models\Store;
use App\Support\Document;
use App\Support\Platform;
use App\Support\StoreAnalytics;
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

    public string $support_email = '';

    public string $hosting_provider = '';

    public string $dpo_name = '';

    public string $dpo_email = '';

    public string $legal_updated_at = '';

    public string $platform_meta_pixel_id = '';

    public string $platform_ga_id = '';

    /** Slug da loja mostrada como vitrine de exemplo na página inicial. */
    public string $demo_store = '';

    /** Logo escolhida no formulário, antes de salvar. */
    public ?TemporaryUploadedFile $logo = null;

    public function mount(): void
    {
        $this->company_name = (string) Setting::get('company_name', '');
        $this->company_document = (string) Setting::get('company_document', '');
        $this->support_email = (string) Setting::get('support_email', '');
        $this->hosting_provider = (string) Setting::get('hosting_provider', '');
        $this->dpo_name = (string) Setting::get('dpo_name', '');
        $this->dpo_email = (string) Setting::get('dpo_email', '');
        $this->legal_updated_at = (string) Setting::get('legal_updated_at', '');
        $this->demo_store = (string) Setting::get('demo_store', '');
        $this->platform_meta_pixel_id = (string) Setting::get('platform_meta_pixel_id', '');
        $this->platform_ga_id = (string) Setting::get('platform_ga_id', '');
    }

    /**
     * Pixel da Meta e Google Analytics da plataforma (site, cadastro e assinatura).
     */
    public function saveAnalytics(): void
    {
        $this->platform_meta_pixel_id = preg_replace('/[\s.\-]/', '', $this->platform_meta_pixel_id);
        $this->platform_ga_id = strtoupper(trim($this->platform_ga_id));

        $this->validate([
            'platform_meta_pixel_id' => ['nullable', 'regex:'.StoreAnalytics::PIXEL_PATTERN],
            'platform_ga_id' => ['nullable', 'regex:'.StoreAnalytics::GA_PATTERN],
        ], [
            'platform_meta_pixel_id.regex' => 'O ID do pixel tem só números (de 10 a 20 dígitos).',
            'platform_ga_id.regex' => 'O ID começa com G-, ex.: G-AB12CD34EF.',
        ]);

        Setting::set('platform_meta_pixel_id', $this->platform_meta_pixel_id ?: null);
        Setting::set('platform_ga_id', $this->platform_ga_id ?: null);

        Notification::make()->title('Pixel e Analytics salvos')->body('Já valem no site, no cadastro e na assinatura. As vitrines continuam usando o Pixel de cada loja.')->success()->send();
    }

    /**
     * Vitrine de exemplo: link "Ver uma loja de exemplo" na página inicial.
     */
    public function saveDemo(): void
    {
        if ($this->demo_store !== '' && ! Store::query()->where('slug', $this->demo_store)->exists()) {
            throw ValidationException::withMessages(['demo_store' => 'Loja não encontrada.']);
        }

        Setting::set('demo_store', $this->demo_store ?: null);

        $store = Platform::demoStore();

        if ($this->demo_store !== '' && ! $store) {
            Notification::make()->title('Salvo, mas o link não vai aparecer')->body('Essa vitrine está fora do ar ou desativada. Escolha uma loja ativa.')->warning()->send();

            return;
        }

        Notification::make()
            ->title($store ? 'Vitrine de exemplo salva' : 'Vitrine de exemplo removida')
            ->body($store ? 'O link já aparece na página inicial.' : 'A página inicial deixa de mostrar o link.')
            ->success()->send();
    }

    /**
     * Dados usados nos Termos de uso e na Política de privacidade.
     */
    public function saveLegal(): void
    {
        $this->validate([
            'support_email' => ['nullable', 'email', 'max:150'],
            'hosting_provider' => ['nullable', 'string', 'max:150'],
            'dpo_name' => ['nullable', 'string', 'max:150'],
            'dpo_email' => ['nullable', 'email', 'max:150'],
            'legal_updated_at' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'support_email.email' => 'E-mail inválido.',
            'dpo_email.email' => 'E-mail inválido.',
            'legal_updated_at.date_format' => 'Data inválida.',
        ]);

        foreach (['support_email', 'hosting_provider', 'dpo_name', 'dpo_email', 'legal_updated_at'] as $key) {
            Setting::set($key, trim($this->{$key}) ?: null);
        }

        Notification::make()->title('Dados dos termos salvos')->body('Já aparecem nos Termos de uso e na Política de privacidade.')->success()->send();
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
            'legalComplete' => Platform::legalComplete(),
            'storeOptions' => Store::query()->orderBy('name')->pluck('name', 'slug')->all(),
            'demoUrl' => Platform::demoStoreUrl(),
        ];
    }
}
