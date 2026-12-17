<?php

namespace App\Models;

use App\Support\SiteAcquisition;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Canal de divulgação da plataforma (Instagram, panfleto, parceiro...). O código (slug) vai no link:
 * exibomais.com.br/?utm_source=panfleto. Visitas e cadastros com esse código aparecem com o nome do canal.
 */
#[Fillable(['name', 'slug', 'is_active'])]
class AcquisitionChannel extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** Mesmo formato das origens registradas: minúsculas, números e hífen. */
    public function setSlugAttribute(?string $value): void
    {
        $this->attributes['slug'] = Str::slug(Str::limit((string) $value, 30, ''));
    }

    public function url(): string
    {
        return SiteAcquisition::shareUrl($this->slug);
    }

    /**
     * Nome de cada canal pelo código (uma consulta por requisição).
     *
     * @return array<string, string>
     */
    public static function names(): array
    {
        return once(fn (): array => static::query()->pluck('name', 'slug')->all());
    }
}
