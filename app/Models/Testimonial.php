<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Depoimento de lojista para a página inicial. Cadastrado pelo admin.
 */
#[Fillable(['name', 'store_name', 'city', 'photo_path', 'text', 'store_url', 'is_published', 'sort'])]
class Testimonial extends Model
{
    /** Quantos aparecem na página inicial. */
    public const ON_HOME = 6;

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'sort' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Apaga a foto antiga ao trocar ou ao excluir o depoimento.
        static::updated(function (Testimonial $t): void {
            if ($t->wasChanged('photo_path') && ($old = $t->getOriginal('photo_path'))) {
                Storage::disk('public')->delete($old);
            }
        });

        static::deleted(function (Testimonial $t): void {
            if ($t->photo_path) {
                Storage::disk('public')->delete($t->photo_path);
            }
        });
    }

    public function scopeForHome(Builder $query): Builder
    {
        return $query->where('is_published', true)->orderBy('sort')->latest('id')->limit(self::ON_HOME);
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    /** Iniciais para quando não há foto. */
    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $first = mb_substr($parts[0] ?? '', 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first.$last);
    }

    /** "Loja Tal · Mogi das Cruzes/SP" */
    public function subtitle(): string
    {
        return collect([$this->store_name, $this->city])->filter()->implode(' · ');
    }
}
