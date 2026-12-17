<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Visita anônima ao site da plataforma (página inicial, termos, cadastro), com a origem.
 * Uma por visitante por dia. Usada no relatório "Origem dos cadastros" do admin.
 */
#[Fillable(['date', 'visitor', 'source', 'landing', 'created_at'])]
class SiteVisit extends Model
{
    use MassPrunable;

    /** Guardamos 13 meses, como os eventos da vitrine. */
    public const KEEP_DAYS = 400;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'created_at' => 'datetime',
        ];
    }

    public function prunable(): Builder
    {
        return static::where('date', '<', now()->subDays(self::KEEP_DAYS)->toDateString());
    }
}
