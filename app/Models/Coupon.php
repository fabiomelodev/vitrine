<?php

namespace App\Models;

use App\Support\Format;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Cupom de desconto da loja. O desconto entra na sacola e na mensagem do WhatsApp.
 */
#[Fillable(['store_id', 'code', 'type', 'value', 'min_subtotal', 'max_uses', 'starts_at', 'ends_at', 'is_active'])]
class Coupon extends Model
{
    public const PERCENT = 'percent';

    public const FIXED = 'fixed';

    /**
     * Mesmos padrões da migration, para o modelo recém-criado já valer sem recarregar do banco.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'uses' => 0,
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_subtotal' => 'decimal:2',
            'max_uses' => 'integer',
            'uses' => 'integer',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Coupon $coupon): void {
            $coupon->code = static::normalize((string) $coupon->code);
        });
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** "verao 10" → "VERAO10". */
    public static function normalize(string $code): string
    {
        return Str::upper(preg_replace('/[^A-Za-z0-9_-]/', '', Str::ascii($code)));
    }

    /**
     * Por que o cupom não vale agora (ou null se vale).
     */
    public function problem(float $subtotal): ?string
    {
        $today = now()->startOfDay();

        return match (true) {
            ! $this->is_active => "O cupom {$this->code} não está ativo.",
            $this->starts_at && $this->starts_at->gt($today) => "O cupom {$this->code} vale a partir de {$this->starts_at->format('d/m')}.",
            $this->ends_at && $this->ends_at->lt($today) => "O cupom {$this->code} expirou.",
            $this->max_uses !== null && $this->uses >= $this->max_uses => "O cupom {$this->code} esgotou.",
            $this->min_subtotal !== null && $subtotal < (float) $this->min_subtotal => 'Faltam '.Format::money((float) $this->min_subtotal - $subtotal)." para usar o cupom {$this->code}.",
            default => null,
        };
    }

    /** O cupom ainda pode ser usado em algum pedido (sem olhar o valor mínimo)? */
    public function isUsable(): bool
    {
        return $this->problem(PHP_FLOAT_MAX) === null;
    }

    public function discountFor(float $subtotal): float
    {
        if ($subtotal <= 0) {
            return 0.0;
        }

        $discount = $this->type === self::FIXED
            ? (float) $this->value
            : $subtotal * (float) $this->value / 100;

        return round(min($discount, $subtotal), 2);
    }

    /** "10% de desconto" ou "R$ 20,00 de desconto". */
    public function label(): string
    {
        $value = $this->type === self::FIXED
            ? Format::money((float) $this->value)
            : rtrim(rtrim(number_format((float) $this->value, 2, ',', ''), '0'), ',').'%';

        return $value.' de desconto'.($this->min_subtotal ? ' acima de '.Format::money((float) $this->min_subtotal) : '');
    }

    /** Link da vitrine que já abre com o cupom aplicado. */
    public function shareUrl(): string
    {
        return $this->store->publicUrl().'?cupom='.$this->code;
    }
}
