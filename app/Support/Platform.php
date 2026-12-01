<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\Store;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Identidade da plataforma: nome (APP_NAME do .env), logo enviada pelo admin
 * e dados da empresa (opcionais), usados no site, nos painéis, nos e-mails e nos termos.
 */
class Platform
{
    /**
     * Nome oficial da plataforma, definido em APP_NAME no .env.
     */
    public static function name(): string
    {
        return (string) config('app.name');
    }

    /**
     * Caminho da logo no disco público (null quando o admin não enviou).
     */
    public static function logoPath(): ?string
    {
        return Setting::get('platform_logo') ?: null;
    }

    public static function logoUrl(): ?string
    {
        $path = static::logoPath();

        return $path ? Storage::disk('public')->url($path) : null;
    }

    /**
     * Loja usada como "vitrine de exemplo" na página inicial (escolhida em Configurações).
     * Só vale se a vitrine estiver no ar.
     */
    public static function demoStore(): ?Store
    {
        $slug = Setting::get('demo_store');

        if (! $slug) {
            return null;
        }

        try {
            $store = Store::query()->where('slug', $slug)->where('is_active', true)->first();
        } catch (Throwable) {
            return null;
        }

        return $store && $store->hasActiveAccess() ? $store : null;
    }

    public static function demoStoreUrl(): ?string
    {
        return static::demoStore()?->publicUrl();
    }

    /*
    |--------------------------------------------------------------------------
    | Termos e privacidade (preenchidos em Configurações, todos opcionais)
    |--------------------------------------------------------------------------
    */

    public static function supportEmail(): ?string
    {
        return Setting::get('support_email');
    }

    public static function hostingProvider(): ?string
    {
        return Setting::get('hosting_provider');
    }

    /**
     * Encarregado de dados (DPO). Sem nome, usa a razão social ou "Equipe <nome>".
     */
    public static function dpoName(): string
    {
        return Setting::get('dpo_name') ?? static::companyName() ?? 'Equipe '.static::name();
    }

    /**
     * E-mail do encarregado. Sem e-mail próprio, usa o de suporte.
     */
    public static function dpoEmail(): ?string
    {
        return Setting::get('dpo_email') ?? static::supportEmail();
    }

    public static function legalUpdatedAt(): ?Carbon
    {
        $value = Setting::get('legal_updated_at');

        try {
            return $value ? Carbon::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Termos e privacidade com os dados principais preenchidos (some o aviso de "modelo").
     */
    public static function legalComplete(): bool
    {
        return filled(static::supportEmail()) && filled(Setting::get('dpo_name')) && static::legalUpdatedAt() !== null;
    }

    /**
     * "pelo e-mail <a>suporte@...</a>" ou, sem e-mail cadastrado, "pelos nossos canais de atendimento".
     */
    public static function contactPhrase(): HtmlString
    {
        return static::emailPhrase(static::supportEmail());
    }

    public static function dpoContactPhrase(): HtmlString
    {
        return static::emailPhrase(static::dpoEmail());
    }

    protected static function emailPhrase(?string $email): HtmlString
    {
        if (! $email) {
            return new HtmlString('pelos nossos canais de atendimento');
        }

        return new HtmlString('pelo e-mail <a href="mailto:'.e($email).'">'.e($email).'</a>');
    }

    public static function companyName(): ?string
    {
        return Setting::get('company_name');
    }

    public static function companyDocument(): ?string
    {
        $digits = Document::digits(Setting::get('company_document'));

        return strlen($digits) === 14
            ? sprintf('%s.%s.%s/%s-%s', substr($digits, 0, 2), substr($digits, 2, 3), substr($digits, 5, 3), substr($digits, 8, 4), substr($digits, 12))
            : null;
    }

    /**
     * "Razão Social · CNPJ 00.000.000/0000-00", só com o que estiver preenchido.
     */
    public static function legalLine(): ?string
    {
        $parts = array_filter([
            static::companyName(),
            static::companyDocument() ? 'CNPJ '.static::companyDocument() : null,
        ]);

        return $parts ? implode(' · ', $parts) : null;
    }

    /**
     * "Razão Social, CNPJ 00.000.000/0000-00", só com o que estiver preenchido.
     */
    public static function identification(): ?string
    {
        $parts = array_filter([
            static::companyName(),
            static::companyDocument() ? 'CNPJ '.static::companyDocument() : null,
        ]);

        return $parts ? implode(', ', $parts) : null;
    }

    /**
     * Trecho para os termos: " operada por Razão Social, CNPJ ..." (ou vazio).
     */
    public static function operatedBy(): string
    {
        $id = static::identification();

        return $id ? ' operada por '.$id : '';
    }
}
