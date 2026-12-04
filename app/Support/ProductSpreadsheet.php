<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;
use Throwable;

/**
 * Cadastro e atualização de produtos por planilha (.xlsx ou .csv).
 *
 * Uma linha por produto. Cores e tamanhos separados por vírgula: todas as combinações são criadas.
 * Produto com o mesmo código (SKU) ou, sem código, com o mesmo nome é ATUALIZADO;
 * célula vazia mantém o que já está cadastrado. As fotos são enviadas depois, no painel:
 * produtos novos entram ocultos da vitrine até ganharem foto.
 */
class ProductSpreadsheet
{
    public const MAX_ROWS = 1000;

    public const CREATE = 'create';

    public const UPDATE = 'update';

    public const ERROR = 'error';

    /**
     * Colunas: chave => [título na planilha, outros nomes aceitos].
     */
    public const COLUMNS = [
        'name' => ['Nome', ['produto', 'nome do produto', 'titulo']],
        'price' => ['Preço', ['preco', 'valor', 'preco de venda']],
        'compare_at_price' => ['Preço antes (promoção)', ['preco antes', 'preco antigo', 'de', 'preco original']],
        'category' => ['Categoria', ['categorias']],
        'colors' => ['Cores', ['cor']],
        'sizes' => ['Tamanhos', ['tamanho', 'numeracao']],
        'description' => ['Descrição', ['descricao', 'detalhes']],
        'sku' => ['Código (SKU)', ['codigo', 'sku', 'referencia', 'ref']],
        'featured' => ['Destaque', ['destacar', 'em destaque']],
    ];

    /** Amostra de cor para os nomes mais comuns (o lojista ajusta depois, se quiser). */
    public const COLOR_HEX = [
        'preto' => '#1C1A17', 'branco' => '#FFFFFF', 'off-white' => '#EFEAE2', 'off white' => '#EFEAE2',
        'bege' => '#D8C8B0', 'areia' => '#D8CBB4', 'nude' => '#E3C4A8', 'caramelo' => '#A8693A',
        'marrom' => '#6B4A34', 'cinza' => '#9A9893', 'chumbo' => '#4A4A48', 'azul' => '#3B5B7A',
        'azul marinho' => '#1F2D4A', 'marinho' => '#1F2D4A', 'jeans' => '#4A6A8F', 'azul claro' => '#A9C4DE',
        'verde' => '#3F6B4A', 'verde militar' => '#4B5320', 'oliva' => '#6B6B3A', 'vermelho' => '#B0322A',
        'vinho' => '#6B1F2A', 'bordo' => '#6B1F2A', 'rosa' => '#E7A3B5', 'rosa claro' => '#F4C9D4',
        'pink' => '#D63F7A', 'lilas' => '#B9A3D0', 'roxo' => '#5E3A7A', 'amarelo' => '#E8C547',
        'mostarda' => '#C9A227', 'laranja' => '#E07A2F', 'terracota' => '#B5562F', 'dourado' => '#C8A24A',
        'prata' => '#C0C0C0', 'estampado' => null, 'animal print' => null,
    ];

    /*
    |--------------------------------------------------------------------------
    | Gerar planilhas (modelo e exportação)
    |--------------------------------------------------------------------------
    */

    /**
     * Modelo vazio com 2 linhas de exemplo e uma aba "Como preencher".
     */
    public static function template(): string
    {
        return static::write([
            ['Vestido midi de linho', 289.9, 349.9, 'Vestidos', 'Off-white, Areia, Preto', 'P, M, G', 'Vestido leve, com amarração na cintura.', 'VES-001', 'sim'],
            ['Bolsa tote couro', 329.9, null, 'Acessórios', 'Caramelo', '', 'Couro legítimo, cabe notebook de 14".', 'BOL-010', 'não'],
        ], withHelp: true);
    }

    /**
     * Produtos atuais da loja no mesmo formato (para atualizar preços e reenviar).
     */
    public static function export(Store $store): string
    {
        $rows = $store->products()->with(['variants', 'category'])->orderBy('name')->get()
            ->map(fn (Product $p) => [
                $p->name,
                (float) $p->price,
                $p->compare_at_price !== null ? (float) $p->compare_at_price : null,
                $p->category?->name ?? '',
                $p->variants->pluck('color')->filter()->unique()->implode(', '),
                $p->variants->pluck('size')->filter()->unique()->implode(', '),
                (string) $p->description,
                (string) $p->sku,
                $p->is_featured ? 'sim' : 'não',
            ])->all();

        return static::write($rows, withHelp: false);
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    protected static function write(array $rows, bool $withHelp): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'produtos-'.Str::random(16).'.xlsx';

        $writer = new XlsxWriter;
        $options = $writer->getOptions();
        $options->setColumnWidth(34, 1);
        $options->setColumnWidth(12, 2, 3);
        $options->setColumnWidth(18, 4);
        $options->setColumnWidth(26, 5, 6);
        $options->setColumnWidth(44, 7);
        $options->setColumnWidth(16, 8, 9);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Produtos');

        $header = (new Style)->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('1C1A17');
        $writer->addRow(Row::fromValues(array_map(fn ($c) => $c[0], array_values(self::COLUMNS)), $header));

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        if ($withHelp) {
            $writer->addNewSheetAndMakeItCurrent()->setName('Como preencher');
            $bold = (new Style)->setFontBold();
            $help = [
                ['Coluna', 'Como preencher'],
                ['Nome', 'Obrigatório. Se já existir um produto com esse nome (ou com o mesmo código), ele é atualizado.'],
                ['Preço', 'Obrigatório. Ex.: 129,90'],
                ['Preço antes (promoção)', 'Opcional. Preço "de" riscado, maior que o preço atual. Ex.: 159,90'],
                ['Categoria', 'Opcional. Se a categoria não existir, ela é criada.'],
                ['Cores', 'Opcional. Separadas por vírgula. Ex.: Preto, Off-white, Azul marinho'],
                ['Tamanhos', 'Opcional. Separados por vírgula. Ex.: P, M, G ou 36, 38, 40'],
                ['Descrição', 'Opcional.'],
                ['Código (SKU)', 'Opcional. Código interno da peça. Quando preenchido, é usado para achar o produto ao atualizar.'],
                ['Destaque', 'Opcional. "sim" para aparecer na aba Destaques da vitrine.'],
                ['', ''],
                ['Fotos', 'Envie depois, no painel, em cada produto. Produtos novos ficam ocultos da vitrine até terem foto.'],
                ['Atualizar', 'Célula vazia mantém o que já está cadastrado. Tamanhos marcados como esgotados continuam esgotados.'],
                ['Limite', 'Até '.self::MAX_ROWS.' linhas por planilha. Não apague a primeira linha (títulos).'],
            ];

            foreach ($help as $i => $line) {
                $writer->addRow(Row::fromValues($line, $i === 0 ? $bold : null));
            }
        }

        $writer->close();

        return $path;
    }

    /*
    |--------------------------------------------------------------------------
    | Ler e conferir
    |--------------------------------------------------------------------------
    */

    /**
     * Lê a planilha e devolve as linhas com o número da linha original.
     *
     * @return list<array{row: int, values: array<string, string>}>
     */
    public static function read(string $path, string $extension): array
    {
        $raw = strtolower($extension) === 'csv' ? static::readCsv($path) : static::readXlsx($path);

        // Primeira linha não vazia = títulos.
        $headerIndex = null;
        foreach ($raw as $i => $cells) {
            if (array_filter($cells, fn ($c) => trim((string) $c) !== '') !== []) {
                $headerIndex = $i;
                break;
            }
        }

        if ($headerIndex === null) {
            throw new RuntimeException('A planilha está vazia.');
        }

        $map = static::mapHeader($raw[$headerIndex]);

        if (! in_array('name', $map, true) || ! in_array('price', $map, true)) {
            throw new RuntimeException('Não encontramos as colunas "Nome" e "Preço" na primeira linha. Use o modelo da planilha.');
        }

        $rows = [];

        foreach ($raw as $i => $cells) {
            if ($i <= $headerIndex) {
                continue;
            }

            $values = [];
            foreach ($map as $col => $key) {
                $values[$key] = static::cellToString($cells[$col] ?? '');
            }

            if (array_filter($values, fn ($v) => $v !== '') === []) {
                continue; // linha em branco
            }

            $rows[] = ['row' => $i + 1, 'values' => $values];
        }

        if (count($rows) > self::MAX_ROWS) {
            throw new RuntimeException('A planilha tem '.count($rows).' produtos. O limite é '.self::MAX_ROWS.' por vez: divida em mais de uma planilha.');
        }

        return $rows;
    }

    /**
     * Confere cada linha e diz o que vai acontecer, sem gravar nada.
     *
     * @param  list<array{row: int, values: array<string, string>}>  $rows
     * @return list<array{row: int, action: string, name: string, errors: list<string>, notes: list<string>, data: array<string, mixed>, product_id: ?int}>
     */
    public static function analyze(Store $store, array $rows): array
    {
        $existing = $store->products()->get(['id', 'name', 'sku']);
        $byName = $existing->keyBy(fn ($p) => static::key($p->name));
        $bySku = $existing->filter(fn ($p) => filled($p->sku))->keyBy(fn ($p) => static::key($p->sku));

        $limit = $store->productLimit();
        $room = $limit === null ? PHP_INT_MAX : max(0, $limit - $existing->count());
        $seen = [];
        $result = [];

        foreach ($rows as ['row' => $row, 'values' => $v]) {
            $errors = [];
            $notes = [];
            $name = Str::limit(trim(preg_replace('/\s+/', ' ', $v['name'] ?? '')), 120, '');
            $price = static::money($v['price'] ?? '');
            $compare = static::money($v['compare_at_price'] ?? '');
            $sku = Str::limit(trim($v['sku'] ?? ''), 60, '');

            $match = ($sku !== '' ? $bySku->get(static::key($sku)) : null) ?? ($name !== '' ? $byName->get(static::key($name)) : null);

            if ($name === '') {
                $errors[] = 'Falta o nome.';
            }

            if (($v['price'] ?? '') === '' && ! $match) {
                $errors[] = 'Falta o preço.';
            } elseif (($v['price'] ?? '') !== '' && ($price === null || $price <= 0)) {
                $errors[] = 'Preço inválido: "'.$v['price'].'".';
            }

            if (($v['compare_at_price'] ?? '') !== '' && $compare === null) {
                $errors[] = 'Preço antes inválido: "'.$v['compare_at_price'].'".';
            } elseif ($compare !== null && $price !== null && $compare <= $price) {
                $notes[] = 'Preço antes menor ou igual ao preço: ignorado.';
                $compare = null;
            }

            $dupKey = $sku !== '' ? 'sku:'.static::key($sku) : 'nome:'.static::key($name);
            if ($name !== '' && isset($seen[$dupKey])) {
                $errors[] = 'Repetido na planilha (linha '.$seen[$dupKey].').';
            }
            $seen[$dupKey] ??= $row;

            $action = $errors !== [] ? self::ERROR : ($match ? self::UPDATE : self::CREATE);

            if ($action === self::CREATE) {
                if ($room <= 0) {
                    $action = self::ERROR;
                    $errors[] = 'Limite de '.$limit.' produtos do plano atingido.';
                } else {
                    $room--;
                }
            }

            $colors = static::list($v['colors'] ?? '', 40);
            $sizes = static::list($v['sizes'] ?? '', 20);

            if (count($colors) * max(1, count($sizes)) > 200) {
                $action = self::ERROR;
                $errors[] = 'Combinações demais de cor e tamanho (máximo 200).';
            }

            $result[] = [
                'row' => $row,
                'action' => $action,
                'name' => $name !== '' ? $name : '(sem nome)',
                'errors' => $errors,
                'notes' => $notes,
                'product_id' => $match?->getKey(),
                'data' => [
                    'name' => $name,
                    'price' => $price,
                    'compare_at_price' => $compare,
                    'compare_given' => ($v['compare_at_price'] ?? '') !== '',
                    'category' => Str::limit(trim($v['category'] ?? ''), 60, ''),
                    'colors' => $colors,
                    'sizes' => $sizes,
                    'description' => Str::limit(trim($v['description'] ?? ''), 3000, ''),
                    'sku' => $sku,
                    'featured' => static::bool($v['featured'] ?? ''),
                ],
            ];
        }

        return $result;
    }

    /**
     * Grava as linhas sem erro. Devolve quantos foram criados e atualizados.
     *
     * @param  list<array<string, mixed>>  $analysis  Resultado de analyze().
     * @return array{created: int, updated: int}
     */
    public static function import(Store $store, array $analysis): array
    {
        $created = 0;
        $updated = 0;
        $categories = $store->categories()->get()->keyBy(fn ($c) => static::key($c->name));

        DB::transaction(function () use ($store, $analysis, &$created, &$updated, $categories): void {
            foreach ($analysis as $line) {
                if ($line['action'] === self::ERROR) {
                    continue;
                }

                $d = $line['data'];
                $product = $line['product_id'] ? $store->products()->find($line['product_id']) : null;
                $isNew = ! $product;
                $product ??= new Product(['store_id' => $store->getKey(), 'is_visible' => false]);

                $product->name = $d['name'];
                if ($d['price'] !== null) {
                    $product->price = $d['price'];
                }
                if ($d['compare_given'] || $isNew) {
                    $product->compare_at_price = $d['compare_at_price'];
                }
                if ($d['description'] !== '') {
                    $product->description = $d['description'];
                }
                if ($d['sku'] !== '') {
                    $product->sku = $d['sku'];
                }
                if ($d['featured'] !== null) {
                    $product->is_featured = $d['featured'];
                }
                if ($d['category'] !== '') {
                    $key = static::key($d['category']);
                    $category = $categories->get($key) ?? $store->categories()->create([
                        'name' => $d['category'],
                        'is_visible' => true,
                        'position' => (int) $store->categories()->max('position') + 1,
                    ]);
                    $categories->put($key, $category);
                    $product->category_id = $category->getKey();
                }

                if ($isNew) {
                    $product->slug = static::uniqueSlug($store, $d['name']);
                    $product->position = (int) $store->products()->max('position') + 1;
                }

                $product->save();

                if ($d['colors'] !== [] || $d['sizes'] !== [] || $isNew) {
                    static::syncVariants($product, $d['colors'], $d['sizes'], $isNew);
                }

                $isNew ? $created++ : $updated++;
            }
        });

        return ['created' => $created, 'updated' => $updated];
    }

    /**
     * Atualiza a grade mantendo o que já existe: cores/tamanhos não informados na planilha
     * continuam como estão, amostras de cor e tamanhos esgotados são preservados.
     *
     * @param  list<string>  $colors
     * @param  list<string>  $sizes
     */
    protected static function syncVariants(Product $product, array $colors, array $sizes, bool $isNew): void
    {
        $state = $isNew ? ['color_options' => [], 'size_options' => [], 'soldout' => []] : VariantGrid::fromProduct($product);
        $currentHex = collect($state['color_options'])->mapWithKeys(fn ($c) => [mb_strtolower($c['name']) => $c['hex'] ?? null]);

        if ($colors !== []) {
            $state['color_options'] = array_map(fn ($name) => [
                'name' => $name,
                'hex' => $currentHex->get(mb_strtolower($name)) ?? (self::COLOR_HEX[static::key($name)] ?? null),
            ], $colors);
        }

        if ($sizes !== []) {
            $state['size_options'] = $sizes;
        }

        VariantGrid::sync($product, $state);
    }

    /*
    |--------------------------------------------------------------------------
    | Auxiliares
    |--------------------------------------------------------------------------
    */

    /**
     * @return array<int, array<int, mixed>>
     */
    protected static function readXlsx(string $path): array
    {
        $reader = new XlsxReader;

        try {
            $reader->open($path);
            $rows = [];

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();

                    if (count($rows) > self::MAX_ROWS + 50) {
                        break;
                    }
                }
                break; // só a primeira aba
            }

            return $rows;
        } catch (Throwable $e) {
            throw new RuntimeException('Não conseguimos abrir a planilha. Salve como .xlsx (Excel) ou .csv e tente de novo.', previous: $e);
        } finally {
            $reader->close();
        }
    }

    /**
     * CSV do Excel brasileiro: separador ";" e, às vezes, acentos em Windows-1252.
     *
     * @return array<int, array<int, string>>
     */
    protected static function readCsv(string $path): array
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($content, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $rows = [];
        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $rows[] = $cells;

            if (count($rows) > self::MAX_ROWS + 50) {
                break;
            }
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @param  array<int, mixed>  $cells
     * @return array<int, string>  índice da coluna => chave
     */
    protected static function mapHeader(array $cells): array
    {
        $map = [];

        foreach ($cells as $i => $cell) {
            $title = static::key((string) $cell);
            $title = trim(preg_replace('/\(.*?\)|\*/', '', $title));

            foreach (self::COLUMNS as $key => [$label, $aliases]) {
                $names = array_map(fn ($n) => trim(preg_replace('/\(.*?\)/', '', static::key($n))), [$label, ...$aliases]);

                if (in_array($title, $names, true) && ! in_array($key, $map, true)) {
                    $map[$i] = $key;
                    break;
                }
            }
        }

        return $map;
    }

    protected static function cellToString(mixed $cell): string
    {
        return match (true) {
            $cell instanceof \DateTimeInterface => $cell->format('d/m/Y'),
            is_float($cell) => rtrim(rtrim(number_format($cell, 2, '.', ''), '0'), '.'),
            is_bool($cell) => $cell ? 'sim' : 'não',
            default => trim((string) $cell),
        };
    }

    /** "R$ 1.299,90" / "1299.9" / "129,9" → 1299.9 */
    public static function money(string $value): ?float
    {
        $v = preg_replace('/[^\d,.\-]/', '', $value);

        if ($v === '' || $v === '-') {
            return null;
        }

        if (str_contains($v, ',')) {
            $v = str_replace(['.', ','], ['', '.'], $v); // formato brasileiro
        } elseif (substr_count($v, '.') > 1) {
            $v = str_replace('.', '', $v); // 1.299.000
        }

        return is_numeric($v) ? round((float) $v, 2) : null;
    }

    /**
     * @return list<string>
     */
    protected static function list(string $value, int $max): array
    {
        return collect(preg_split('/[,;\/|]+/', $value))
            ->map(fn ($s) => Str::limit(trim(preg_replace('/\s+/', ' ', (string) $s)), $max, ''))
            ->filter()
            ->unique(fn ($s) => mb_strtolower($s))
            ->values()
            ->all();
    }

    protected static function bool(string $value): ?bool
    {
        $v = static::key($value);

        return match (true) {
            $v === '' => null,
            in_array($v, ['sim', 's', 'x', '1', 'yes', 'true', 'verdadeiro'], true) => true,
            default => false,
        };
    }

    /** Comparação sem acento, maiúscula ou espaço extra. */
    public static function key(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii($value))));
    }

    protected static function uniqueSlug(Store $store, string $name): string
    {
        $base = Str::limit(Str::slug($name), 130, '') ?: 'produto';
        $slug = $base;
        $i = 2;

        while ($store->products()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /**
     * @param  list<array<string, mixed>>  $analysis
     * @return array{create: int, update: int, error: int}
     */
    public static function counts(array $analysis): array
    {
        $c = Collection::make($analysis)->countBy('action');

        return ['create' => $c[self::CREATE] ?? 0, 'update' => $c[self::UPDATE] ?? 0, 'error' => $c[self::ERROR] ?? 0];
    }
}
