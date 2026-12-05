<?php

namespace Tests\Feature;

use App\Livewire\Instagram\ArtesIndex;
use App\Livewire\Instagram\PostComposer;
use App\Models\InstagramArte;
use App\Models\Product;
use App\Models\User;
use App\Services\Instagram\InstagramImages;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class InstagramArtesTest extends TestCase
{
    private User $user;
    private string $chave;
    private Product $pai;
    private Product $preta;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->string('phone')->nullable(); $t->text('preferences')->nullable(); $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->text('description')->nullable();
            $t->decimal('price', 10, 2)->default(0); $t->decimal('price_sale', 10, 2)->default(0);
            $t->integer('stock_quantity')->default(0); $t->unsignedBigInteger('user_id');
            $t->string('product_code')->nullable(); $t->string('image')->nullable(); $t->string('status')->nullable(); $t->string('tipo')->nullable();
            $t->unsignedBigInteger('parent_id')->nullable(); $t->string('variation_value')->nullable(); $t->boolean('made_to_order')->default(false);
            $t->timestamps();
        });
        Schema::create('product_images', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('product_id'); $t->string('filename'); $t->string('alt_text')->nullable(); $t->string('source')->nullable(); $t->integer('sort_order')->default(0); $t->timestamps();
        });
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_11_04_120000_create_instagram_tables.php', '--force' => true]);
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_11_06_100000_add_reels_and_results_to_instagram_posts.php', '--force' => true]);
        Artisan::call('migrate', ['--path' => 'database/migrations/2026_12_05_100000_create_instagram_artes_table.php', '--force' => true]);
        Schema::create('robo_tokens', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->string('token_hash', 64); $t->string('nome')->nullable(); $t->timestamp('last_used_at')->nullable(); $t->timestamps();
        });

        $this->user = User::forceCreate(['name' => 'Stylo', 'email' => 's@s.test', 'password' => 'x']);
        $this->chave = str_repeat('k', 56);
        DB::table('robo_tokens')->insert(['user_id' => $this->user->id, 'token_hash' => hash('sha256', $this->chave), 'nome' => 'PC']);
        $this->pai = Product::withoutGlobalScopes()->forceCreate(['name' => 'Banqueta Alta', 'user_id' => $this->user->id, 'product_code' => 'BQA', 'price_sale' => 299]);
        $this->preta = Product::withoutGlobalScopes()->forceCreate(['name' => 'Banqueta Alta Preta', 'user_id' => $this->user->id, 'product_code' => 'BQA-PRE', 'parent_id' => $this->pai->id, 'variation_value' => 'Preta', 'price_sale' => 299]);
    }

    private function enviar(string $codigo, string $formato, int $w = 800, int $h = 800, array $extra = [])
    {
        return $this->withHeader('Authorization', 'Bearer ' . $this->chave)->post('/robo-api/artes', $extra + [
            'codigo' => $codigo, 'formato' => $formato, 'arquivo' => UploadedFile::fake()->image('a.png', $w, $h),
        ]);
    }

    public function test_robo_sem_chave_nao_entra(): void
    {
        $this->post('/robo-api/artes', ['codigo' => 'BQA'])->assertStatus(401);
    }

    public function test_arte_da_variacao_fica_ligada_ao_pai_e_a_variacao_no_tamanho_certo(): void
    {
        $r = $this->enviar('BQA-PRE', 'post', 900, 900)->assertCreated();

        $a = InstagramArte::findOrFail($r->json('arte.id'));
        $this->assertSame($this->pai->id, $a->product_id);
        $this->assertSame($this->preta->id, $a->variation_id);
        $this->assertSame('variacao', $a->papel);
        $this->assertSame(InstagramArte::NOVA, $a->status);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($a->arquivo));
        $this->assertSame([1080, 1350], [$w, $h]);
    }

    public function test_story_sai_em_1080x1920_e_capa_do_pai(): void
    {
        $a = InstagramArte::findOrFail($this->enviar('BQA', 'story', 1024, 1024)->json('arte.id'));
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($a->arquivo));
        $this->assertSame([1080, 1920], [$w, $h]);
        $this->assertNull($a->variation_id);
        $this->assertSame('novidade', $a->papel);

        $capa = InstagramArte::findOrFail($this->enviar('BQA', 'post', 640, 480)->json('arte.id'));
        $this->assertSame('capa', $capa->papel);
    }

    public function test_mesma_imagem_nao_duplica(): void
    {
        $file = UploadedFile::fake()->image('a.png', 500, 500);
        $h = ['Authorization' => 'Bearer ' . $this->chave];
        $this->withHeaders($h)->post('/robo-api/artes', ['codigo' => 'BQA', 'formato' => 'post', 'arquivo' => $file])->assertCreated();
        $this->withHeaders($h)->post('/robo-api/artes', ['codigo' => 'BQA', 'formato' => 'post', 'arquivo' => $file])->assertOk()->assertJsonPath('repetida', true);
        $this->assertSame(1, InstagramArte::count());
    }

    public function test_produto_que_nao_esta_no_site(): void
    {
        $this->enviar('XYZ', 'post')->assertNotFound();
    }

    public function test_contagem_por_codigo(): void
    {
        $this->enviar('BQA', 'post');
        $this->enviar('BQA-PRE', 'post', 700, 700);
        $this->enviar('BQA', 'story', 600, 600);

        $r = $this->withHeader('Authorization', 'Bearer ' . $this->chave)->get('/robo-api/artes?codigos=BQA,BQA-PRE,NAO')->assertOk();
        $r->assertJsonPath('artes.bqa.total', 3)
            ->assertJsonPath('artes.bqa.post', 2)
            ->assertJsonPath('artes.bqa.story', 1)
            ->assertJsonPath('artes.bqa.novas', 3)
            ->assertJsonPath('artes.bqa-pre.desta_variacao', 1);
        $this->assertArrayNotHasKey('nao', $r->json('artes'));
    }

    public function test_outra_conta_nao_ve_nem_aprova(): void
    {
        $id = $this->enviar('BQA', 'post')->json('arte.id');
        $outro = User::forceCreate(['name' => 'Outro', 'email' => 'o@o.test', 'password' => 'x']);
        $this->actingAs($outro);
        Livewire::test(ArtesIndex::class)->call('aprovar', $id);
        $this->assertSame(InstagramArte::NOVA, InstagramArte::find($id)->status);
    }

    public function test_aprovar_descartar_postada(): void
    {
        $a = $this->enviar('BQA', 'post')->json('arte.id');
        $b = $this->enviar('BQA-PRE', 'post', 700, 700)->json('arte.id');
        $this->actingAs($this->user);

        $lw = Livewire::test(ArtesIndex::class)->assertSet('aba', 'novas')->assertSee('Banqueta Alta');
        $lw->call('descartar', $b);
        $this->assertSame(InstagramArte::DESCARTADA, InstagramArte::find($b)->status);
        $lw->call('aprovarProduto', $this->pai->id);
        $this->assertSame(InstagramArte::APROVADA, InstagramArte::find($a)->status);
        $this->assertSame(InstagramArte::DESCARTADA, InstagramArte::find($b)->status);
        $lw->call('marcarPostada', $a);
        $this->assertSame(InstagramArte::POSTADA, InstagramArte::find($a)->status);
        $lw->call('voltarAprovada', $a);
        $this->assertSame(InstagramArte::APROVADA, InstagramArte::find($a)->status);
        $lw->call('excluir', $b);
        $this->assertNull(InstagramArte::withTrashed()->find($b));

        Livewire::test(ArtesIndex::class)->assertSet('aba', 'aprovadas')->assertSee('Banqueta Alta');
    }

    public function test_novo_post_com_artes_prontas(): void
    {
        $a = $this->enviar('BQA', 'story', 600, 600)->json('arte.id');
        $this->actingAs($this->user);
        Schema::create('promotions', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->unsignedBigInteger('product_id')->nullable(); $t->string('status')->nullable();
            $t->timestamp('starts_at')->nullable(); $t->timestamp('ends_at')->nullable(); $t->timestamps();
        });
        InstagramArte::whereKey($a)->update(['status' => InstagramArte::APROVADA]);

        $lw = Livewire::withQueryParams(['produto' => $this->pai->id, 'artes' => (string) $a, 'tipo' => 'story'])->test(PostComposer::class);
        $url = InstagramArte::find($a)->url();
        $lw->assertSet('kind', 'story')->assertSet('picked', [$url]);
    }

    public function test_recorte_cover_preenche_tudo(): void
    {
        $img = imagecreatetruecolor(400, 100);
        ob_start(); imagepng($img); $png = ob_get_clean();
        [$w, $h] = getimagesizefromstring(InstagramImages::coverJpeg($png, 1080, 1350));
        $this->assertSame([1080, 1350], [$w, $h]);
    }
}
