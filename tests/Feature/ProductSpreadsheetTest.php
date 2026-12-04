<?php

namespace Tests\Feature;

use App\Filament\Painel\Resources\Products\Pages\ImportProducts;
use App\Models\Product;
use App\Models\Store;
use App\Support\ProductSpreadsheet;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class ProductSpreadsheetTest extends TestCase
{
    use RefreshDatabase;

    protected Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->store = Store::where('slug', 'atelierlume')->firstOrFail();
    }

    protected function csv(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $content);

        return $path;
    }

    public function test_template_can_be_read_back(): void
    {
        $rows = ProductSpreadsheet::read(ProductSpreadsheet::template(), 'xlsx');

        $this->assertCount(2, $rows);
        $this->assertSame('Vestido midi de linho', $rows[0]['values']['name']);
        $this->assertSame('Off-white, Areia, Preto', $rows[0]['values']['colors']);
        $this->assertSame(289.9, ProductSpreadsheet::money($rows[0]['values']['price']));
    }

    public function test_brazilian_excel_csv_creates_products_hidden_with_variants(): void
    {
        $content = "Nome;Preço;Preço antes (promoção);Categoria;Cores;Tamanhos;Descrição;Código (SKU);Destaque\n"
            ."Saia plissada;R$ 1.299,90;;Saias Novas;Preto, Azul marinho;P, M, G;Saia longa;SAI-1;sim\n"
            ."Sem preço;;;;;;;;\n";
        $path = $this->csv(mb_convert_encoding($content, 'Windows-1252', 'UTF-8'));

        $analysis = ProductSpreadsheet::analyze($this->store, ProductSpreadsheet::read($path, 'csv'));

        $this->assertSame(['create' => 1, 'update' => 0, 'error' => 1], ProductSpreadsheet::counts($analysis));
        $this->assertContains('Falta o preço.', $analysis[1]['errors']);

        ProductSpreadsheet::import($this->store, $analysis);

        $product = Product::where('store_id', $this->store->id)->where('name', 'Saia plissada')->with('variants', 'category')->firstOrFail();
        $this->assertEquals(1299.90, $product->price);
        $this->assertFalse($product->is_visible, 'Sem foto, entra oculto.');
        $this->assertTrue($product->is_featured);
        $this->assertSame('Saias Novas', $product->category->name);
        $this->assertCount(6, $product->variants);
        $this->assertSame('#1F2D4A', $product->variants->firstWhere('color', 'Azul marinho')->color_hex);
    }

    public function test_existing_product_is_updated_keeping_sold_out_sizes(): void
    {
        $product = Product::where('slug', 'vestido-midi-de-linho')->with('variants')->firstOrFail();
        $soldOut = $product->variants->firstWhere('is_available', true);
        $soldOut->update(['is_available' => false]);
        $variantCount = $product->variants->count();

        $path = $this->csv("Nome,Preço,Descrição\n\"VESTIDO MIDI DE LINHO\",\"199,90\",\n");
        $analysis = ProductSpreadsheet::analyze($this->store, ProductSpreadsheet::read($path, 'csv'));

        $this->assertSame(ProductSpreadsheet::UPDATE, $analysis[0]['action']);

        $result = ProductSpreadsheet::import($this->store, $analysis);
        $this->assertSame(['created' => 0, 'updated' => 1], $result);

        $product->refresh()->load('variants');
        $this->assertEquals(199.90, $product->price);
        $this->assertNotEmpty($product->description, 'Célula vazia mantém a descrição.');
        $this->assertCount($variantCount, $product->variants, 'Sem cores/tamanhos na planilha, a grade fica igual.');
        $this->assertFalse($product->variants->firstWhere('id', $soldOut->id)->is_available);
    }

    public function test_bad_header_is_rejected(): void
    {
        $this->expectExceptionMessage('Não encontramos as colunas "Nome" e "Preço"');

        ProductSpreadsheet::read($this->csv("Produto X;Valor Y\nA;1\n"), 'csv');
    }

    public function test_import_page_flow(): void
    {
        $this->actingAs($this->store->users()->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('painel'));
        Filament::setTenant($this->store);

        $this->get('/painel/atelierlume/products/importar')->assertOk()->assertSee('Baixar modelo');

        $file = UploadedFile::fake()->createWithContent('produtos.csv', "Nome;Preço\nCamisa listrada;89,90\n");

        Livewire::test(ImportProducts::class)
            ->call('analyze')
            ->assertHasErrors('data.spreadsheet')
            ->fillForm(['spreadsheet' => $file])
            ->call('analyze')
            ->assertSee('Confira antes de importar')
            ->assertSee('Camisa listrada')
            ->call('import')
            ->assertSee('1 produto criado');

        $this->assertTrue(Product::where('store_id', $this->store->id)->where('name', 'Camisa listrada')->exists());
    }
}
