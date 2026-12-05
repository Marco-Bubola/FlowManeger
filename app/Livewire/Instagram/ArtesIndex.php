<?php

namespace App\Livewire\Instagram;

use App\Livewire\Concerns\WithInfiniteScroll;
use App\Models\InstagramArte;
use App\Models\InstagramSetting;
use App\Models\Product;
use App\Services\Instagram\CaptionBuilder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Instagram › Artes: as imagens de post e story que o robô cria no Canva, agrupadas por produto.
 * A pessoa aprova (ou descarta), baixa, copia a legenda, compartilha direto no Instagram ou abre no Novo post.
 */
class ArtesIndex extends Component
{
    use WithPagination, WithInfiniteScroll;

    public const ABAS = ['novas', 'aprovadas', 'postadas', 'todas', 'descartadas'];

    #[Url(as: 'aba', except: '')]
    public string $aba = '';

    #[Url(as: 'formato', except: 'todos')]
    public string $formato = 'todos';

    #[Url(as: 'busca', except: '')]
    public string $busca = '';

    #[Url(as: 'produto', except: null)]
    public ?int $produto = null;

    public function mount(): void
    {
        if (! in_array($this->aba, self::ABAS, true)) {
            // Abre nas novas quando o robô mandou alguma; senão nas aprovadas (prontas para postar).
            $this->aba = $this->base()->where('status', InstagramArte::NOVA)->exists() ? 'novas' : 'aprovadas';
        }
    }

    public function setAba(string $aba): void
    {
        $this->aba = in_array($aba, self::ABAS, true) ? $aba : 'novas';
        $this->resetPage();
    }

    public function setFormato(string $f): void
    {
        $this->formato = in_array($f, ['todos', 'post', 'story'], true) ? $f : 'todos';
        $this->resetPage();
    }

    public function updatedBusca(): void
    {
        $this->resetPage();
    }

    public function limparProduto(): void
    {
        $this->produto = null;
        $this->resetPage();
    }

    private function base()
    {
        return InstagramArte::ofUser(Auth::id());
    }

    private function arte(int $id): ?InstagramArte
    {
        return $this->base()->find($id);
    }

    public function aprovar(int $id): void
    {
        $a = $this->arte($id);
        if ($a && in_array($a->status, [InstagramArte::NOVA, InstagramArte::DESCARTADA], true)) {
            $a->update(['status' => InstagramArte::APROVADA, 'aprovada_em' => now()]);
        }
    }

    public function descartar(int $id): void
    {
        $a = $this->arte($id);
        if ($a && $a->status !== InstagramArte::POSTADA) {
            $a->update(['status' => InstagramArte::DESCARTADA]);
        }
    }

    /** Aprova todas as novas de um produto de uma vez. */
    public function aprovarProduto(int $productId): void
    {
        $this->base()->where('product_id', $productId)->where('status', InstagramArte::NOVA)
            ->update(['status' => InstagramArte::APROVADA, 'aprovada_em' => now()]);
        $this->dispatch('notify', type: 'success', message: 'Artes aprovadas. Já aparecem para postar.');
    }

    /** Postou pelo celular (Compartilhar): marca como postada para sair da fila. */
    public function marcarPostada(int $id): void
    {
        $a = $this->arte($id);
        if ($a && $a->status !== InstagramArte::DESCARTADA) {
            $a->update(['status' => InstagramArte::POSTADA, 'postada_em' => now()]);
        }
    }

    public function voltarAprovada(int $id): void
    {
        $a = $this->arte($id);
        if ($a && $a->status === InstagramArte::POSTADA) {
            $a->update(['status' => InstagramArte::APROVADA, 'postada_em' => null]);
        }
    }

    public function excluir(int $id): void
    {
        $a = $this->arte($id);
        if ($a && $a->status === InstagramArte::DESCARTADA) {
            $a->deleteFile();
            $a->forceDelete();
        }
    }

    private function filtradas()
    {
        $q = $this->base();
        match ($this->aba) {
            'novas' => $q->where('status', InstagramArte::NOVA),
            'aprovadas' => $q->where('status', InstagramArte::APROVADA),
            'postadas' => $q->where('status', InstagramArte::POSTADA),
            'descartadas' => $q->where('status', InstagramArte::DESCARTADA),
            default => $q->where('status', '!=', InstagramArte::DESCARTADA),
        };
        if ($this->formato !== 'todos') {
            $q->where('formato', $this->formato);
        }
        if ($this->produto) {
            $q->where('product_id', $this->produto);
        }
        $busca = trim($this->busca);
        if ($busca !== '') {
            $ids = Product::where('user_id', Auth::id())
                ->where(fn ($w) => $w->where('name', 'like', "%{$busca}%")->orWhere('product_code', 'like', "%{$busca}%"))
                ->pluck('parent_id', 'id')->map(fn ($parent, $id) => $parent ?: $id)->values()->unique();
            $q->whereIn('product_id', $ids);
        }

        return $q;
    }

    public function render()
    {
        $uid = Auth::id();
        $counts = $this->base()->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');

        // Produtos que têm artes nesta aba (rolagem infinita por produto)
        $produtosQ = Product::where('user_id', $uid)->whereNull('parent_id')
            ->whereIn('id', $this->filtradas()->select('product_id'))
            ->orderByDesc(
                InstagramArte::selectRaw('max(created_at)')->whereColumn('instagram_artes.product_id', 'products.id')
            );
        $produtos = $this->infinitePaginate($produtosQ, 8);

        $artes = $this->filtradas()->whereIn('product_id', $produtos->pluck('id'))
            ->with('variation:id,name,variation_value,product_code')
            ->orderByRaw("case formato when 'post' then 0 else 1 end")
            ->orderByRaw("case papel when 'capa' then 0 when 'variacao' then 1 when 'medidas' then 2 when 'detalhe' then 3 when 'novidade' then 4 else 5 end")
            ->orderBy('id')->get()->groupBy('product_id');

        $setting = InstagramSetting::forUser($uid);
        $legendas = [];
        foreach ($produtos as $p) {
            try {
                $legendas[$p->id] = CaptionBuilder::build($setting, $p, $p->livePromotion());
            } catch (\Throwable $e) {
                $legendas[$p->id] = $p->name;
            }
        }

        return view('livewire.instagram.artes-index', [
            'produtos' => $produtos,
            'artes' => $artes,
            'counts' => $counts,
            'legendas' => $legendas,
            'filtroProduto' => $this->produto ? Product::where('user_id', $uid)->find($this->produto) : null,
            'setting' => $setting,
        ]);
    }
}
