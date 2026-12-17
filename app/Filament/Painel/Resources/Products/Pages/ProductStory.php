<?php

namespace App\Filament\Painel\Resources\Products\Pages;

use App\Filament\Painel\Resources\Products\ProductResource;
use App\Models\Product;
use App\Models\Store;
use App\Support\Format;
use Filament\Facades\Filament;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;

/**
 * "Imagem para stories": monta no navegador (canvas) uma imagem 1080×1920 do produto
 * para baixar ou compartilhar direto no Instagram/WhatsApp. Nada é gerado no servidor.
 */
class ProductStory extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ProductResource::class;

    protected string $view = 'filament.painel.pages.product-story';

    protected static ?string $breadcrumb = 'Imagem para stories';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return 'Imagem para stories';
    }

    public function getSubheading(): ?string
    {
        return $this->record->name;
    }

    /**
     * Caminho relativo (/storage/...): a imagem fica no mesmo endereço do painel
     * e o navegador deixa desenhar no canvas sem bloqueio.
     */
    protected static function sameOrigin(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        $parts = parse_url($url);

        return ($parts['path'] ?? '').(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    protected function getViewData(): array
    {
        /** @var Product $product */
        $product = $this->record;
        /** @var Store $store */
        $store = Filament::getTenant();

        $photos = collect($product->allImagePaths())
            ->map(fn (string $path) => [
                'full' => static::sameOrigin(Format::image($path)),
                'thumb' => static::sameOrigin(Format::image($path, thumb: true)),
            ])
            ->values()
            ->all();

        $productUrl = url($store->slug.'/p/'.$product->slug).'?utm_source=instagram';

        return [
            'photos' => $photos,
            'storyData' => [
                'storeName' => $store->name,
                'logo' => static::sameOrigin(Format::image($store->logo_path)),
                'name' => $product->name,
                'price' => (float) $product->price,
                'compare' => $product->isOnSale() ? (float) $product->compare_at_price : null,
                'sizes' => $product->variants->where('is_available', true)->pluck('size')->filter()->unique()->values()->all(),
                'link' => preg_replace('#^https?://(www\.)?#', '', $store->publicUrl()),
                'fileName' => 'stories-'.$product->slug.'.png',
            ],
            'productUrl' => $productUrl,
            'editUrl' => ProductResource::getUrl('edit', ['record' => $product]),
        ];
    }
}
