<?php

namespace App\Http\Controllers\Robo;

use App\Http\Controllers\Controller;
use App\Models\InstagramArte;
use App\Models\Product;
use App\Services\Instagram\InstagramImages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Artes do Instagram que o robô cria no Canva.
 *
 * GET  /robo-api/artes   ?codigos=A,B  quantas artes cada produto (família toda) já tem no site
 * POST /robo-api/artes   codigo, formato (post|story), papel, estilo, lote, arquivo
 *
 * A arte chega como "nova" e só aparece para postar depois que a pessoa aprova no app.
 */
class ArtesController extends Controller
{
    private const MAX_KB = 20480;

    public function index(Request $request): JsonResponse
    {
        $codigos = collect(explode(',', (string) $request->query('codigos', '')))
            ->map(fn ($c) => trim($c))->filter()->unique()->take(300)->values();
        $uid = $request->user()->id;
        $produtos = $this->porCodigo($uid, $codigos->all());
        $raizes = $produtos->map(fn (Product $p) => $p->parent_id ?: $p->id)->unique()->values();
        $artes = InstagramArte::ofUser($uid)->whereIn('product_id', $raizes)
            ->where('status', '!=', InstagramArte::DESCARTADA)
            ->get(['id', 'product_id', 'variation_id', 'formato', 'status']);

        $res = [];
        foreach ($produtos as $k => $p) {
            $raiz = $p->parent_id ?: $p->id;
            $da = $artes->where('product_id', $raiz);
            $res[$k] = [
                'codigo' => $p->product_code,
                'produto_id' => $raiz,
                'nome' => $p->name,
                'total' => $da->count(),
                'post' => $da->where('formato', 'post')->count(),
                'story' => $da->where('formato', 'story')->count(),
                'novas' => $da->where('status', InstagramArte::NOVA)->count(),
                'aprovadas' => $da->where('status', InstagramArte::APROVADA)->count(),
                'postadas' => $da->where('status', InstagramArte::POSTADA)->count(),
                'desta_variacao' => $p->parent_id ? $da->where('variation_id', $p->id)->count() : null,
            ];
        }

        return response()->json(['artes' => $res]);
    }

    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'codigo' => ['required', 'string', 'max:100'],
            'formato' => ['required', 'in:post,story'],
            'papel' => ['nullable', 'in:' . implode(',', array_keys(InstagramArte::PAPEIS))],
            'estilo' => ['nullable', 'string', 'max:40'],
            'lote' => ['nullable', 'string', 'max:40'],
            'arquivo' => ['required', 'file', 'max:' . self::MAX_KB, 'mimes:jpg,jpeg,png,webp'],
        ]);
        $uid = $request->user()->id;
        $p = $this->porCodigo($uid, [$dados['codigo']])->first();
        abort_unless($p, 404, 'Produto ' . $dados['codigo'] . ' não está no site. Cadastre antes de mandar as artes.');

        $raiz = $p->parent_id ?: $p->id;
        $bruto = (string) file_get_contents($request->file('arquivo')->getRealPath());
        $sha1 = sha1($bruto);
        $igual = InstagramArte::ofUser($uid)->where('product_id', $raiz)->where('sha1', $sha1)->where('formato', $dados['formato'])->first();
        if ($igual) {
            return response()->json(['arte' => $this->resumo($igual), 'repetida' => true]);
        }

        [, $W, $H] = InstagramArte::FORMATOS[$dados['formato']];
        $jpeg = InstagramImages::coverJpeg($bruto, $W, $H);
        abort_unless($jpeg, 422, 'Não deu para abrir a imagem.');
        $caminho = 'instagram-artes/' . $uid . '/' . $raiz . '/' . Str::random(24) . '.jpg';
        Storage::disk('public')->put($caminho, $jpeg);

        $papel = $dados['papel'] ?? ($dados['formato'] === 'story' ? 'novidade' : ($p->parent_id ? 'variacao' : 'capa'));
        $arte = InstagramArte::create([
            'user_id' => $uid,
            'product_id' => $raiz,
            'variation_id' => $p->parent_id ? $p->id : null,
            'formato' => $dados['formato'],
            'papel' => $papel,
            'status' => InstagramArte::NOVA,
            'origem' => 'robo',
            'arquivo' => $caminho,
            'sha1' => $sha1,
            'estilo' => $dados['estilo'] ?? null,
            'lote' => $dados['lote'] ?? null,
        ]);

        return response()->json(['arte' => $this->resumo($arte), 'repetida' => false], 201);
    }

    private function resumo(InstagramArte $a): array
    {
        return [
            'id' => $a->id,
            'produto_id' => $a->product_id,
            'variacao_id' => $a->variation_id,
            'formato' => $a->formato,
            'papel' => $a->papel,
            'status' => $a->status,
            'link' => route('instagram.artes', ['produto' => $a->product_id]),
        ];
    }

    /** Produtos pelo código (pai ou variação), chave = código em minúsculas. */
    private function porCodigo(int $uid, array $codigos)
    {
        if (! $codigos) {
            return collect();
        }

        return Product::withoutGlobalScope('team_visibility')->where('user_id', $uid)
            ->whereIn('product_code', $codigos)->orderBy('id')->get()
            ->unique(fn (Product $p) => mb_strtolower((string) $p->product_code))
            ->keyBy(fn (Product $p) => mb_strtolower((string) $p->product_code));
    }
}
