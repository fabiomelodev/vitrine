<?php

namespace App\Support;

use App\Models\Coupon;
use App\Models\Store;

/**
 * Cupom escolhido pela cliente, guardado na sessão (por loja), junto da sacola.
 * O desconto é sempre recalculado com os dados do banco.
 */
class CartCoupon
{
    public function __construct(protected Store $store) {}

    public static function for(Store $store): self
    {
        return new self($store);
    }

    /**
     * Fora de "cart.{loja}": a sessão usa notação de ponto, e "cart.{loja}.coupon"
     * gravaria o cupom dentro do array de linhas da sacola.
     */
    protected function key(): string
    {
        return 'cart_coupon.'.$this->store->getKey();
    }

    /** A loja tem algum cupom que pode ser usado agora? (para mostrar o campo na sacola) */
    public function storeHasCoupons(): bool
    {
        return Coupon::query()
            ->where('store_id', $this->store->getKey())
            ->where('is_active', true)
            ->get()
            ->contains(fn (Coupon $c) => $c->isUsable());
    }

    public function find(string $code): ?Coupon
    {
        $code = Coupon::normalize($code);

        return $code === '' ? null : Coupon::query()
            ->where('store_id', $this->store->getKey())
            ->where('code', $code)
            ->first();
    }

    /**
     * Aplica o código. Devolve o erro (ou null se aplicou).
     * Só barra o que impede de vez (não existe, inativo, expirado, esgotado);
     * o valor mínimo é conferido na sacola, que mostra quanto falta.
     */
    public function apply(string $code): ?string
    {
        $coupon = $this->find($code);

        if (! $coupon) {
            return 'Cupom não encontrado. Confira o código.';
        }

        if (! $coupon->isUsable()) {
            return $coupon->problem(PHP_FLOAT_MAX);
        }

        session([$this->key() => $coupon->getKey()]);

        return null;
    }

    public function current(): ?Coupon
    {
        $id = session($this->key());

        if (! $id) {
            return null;
        }

        $coupon = Coupon::query()->where('store_id', $this->store->getKey())->find($id);

        if (! $coupon) {
            $this->clear();
        }

        return $coupon;
    }

    public function clear(): void
    {
        session()->forget($this->key());
    }

    /**
     * Resumo para a sacola: subtotal, desconto, total e aviso (ex.: falta valor mínimo).
     *
     * @return array{coupon: ?Coupon, subtotal: float, discount: float, total: float, problem: ?string}
     */
    public function summary(float $subtotal): array
    {
        $coupon = $this->current();
        $problem = $coupon?->problem($subtotal);
        $discount = $coupon && ! $problem ? $coupon->discountFor($subtotal) : 0.0;

        return [
            'coupon' => $coupon,
            'subtotal' => round($subtotal, 2),
            'discount' => $discount,
            'total' => round($subtotal - $discount, 2),
            'problem' => $problem,
        ];
    }
}
