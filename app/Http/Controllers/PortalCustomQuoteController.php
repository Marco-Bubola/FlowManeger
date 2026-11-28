<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use App\Services\Quotes\QuoteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Portal: "Pedir orçamento" (produto sob medida ou reforma, com fotos) e
 * "Quero em outra cor" (?produto=ID). Funciona com ou sem login. O pedido vira
 * um orçamento com situação "Pedido novo" na área de Orçamentos do app.
 */
class PortalCustomQuoteController extends Controller
{
    protected function product(int $userId, ?int $id): ?Product
    {
        if (!$id) {
            return null;
        }

        return Product::withoutGlobalScope('team_visibility')->where('user_id', $userId)->whereIn('status', ['active', 'ativo'])->find($id);
    }

    /** Opções que a família do produto já tem (as cores que a loja já fez). */
    protected function familyOptions(?Product $p): array
    {
        if (!$p) {
            return [];
        }
        $root = (int) ($p->parent_id ?: $p->id);

        return Product::withoutGlobalScope('team_visibility')->where('user_id', $p->user_id)
            ->where(fn ($q) => $q->where('id', $root)->orWhere('parent_id', $root))
            ->pluck('variation_value')->map(fn ($v) => trim((string) $v))->filter()
            ->reject(fn ($v) => preg_match('/^(R\$\s*)?[\d.,]+$/u', $v) || preg_match('/escolha/iu', $v))->unique()->values()->all();
    }

    /**
     * Cores do catálogo da loja (Orçamentos › Estofados e cores) para o cliente escolher,
     * só das partes que a peça tem: sem madeira, a madeira não aparece.
     * [{key, name, items: [[nome, hex, material, img, extra]]}]. Sem catálogo: [] (usa a lista antiga).
     */
    protected function catalogGroups(int $userId, ?Product $p): array
    {
        $cats = \App\Services\Choices\ChoiceService::catalogs($userId)
            ->map(fn ($c) => tap($c, fn ($c) => $c->setRelation('items', $c->items->where('active', true)->values())))
            ->filter(fn ($c) => $c->items->isNotEmpty())->values();
        if ($cats->isEmpty()) {
            return [];
        }
        $isWood = fn ($c) => $c->kind === 'outro' && \App\Livewire\Products\Concerns\FurnitureVariations::fvIsWood($c->name);
        $part = fn ($c) => $c->kind === 'ferragem' ? 'ferragem' : ($c->kind === 'estofado' ? 'estofado' : ($isWood($c) ? 'madeira' : 'outro'));

        $parts = null; // null = mostra tudo
        if ($p) {
            $root = $p->parent_id ? (Product::withoutGlobalScope('team_visibility')->find($p->parent_id) ?? $p) : $p;
            $family = Product::withoutGlobalScope('team_visibility')->where('user_id', $userId)
                ->where(fn ($q) => $q->where('id', $root->id)->orWhere('parent_id', $root->id))->get(['name', 'variation_value', 'choice_lists']);
            $text = Str::lower(Str::ascii($root->name . ' ' . $root->description . ' ' . $family->pluck('name')->implode(' ') . ' ' . $family->pluck('variation_value')->implode(' ')));
            $parts = [];
            if (preg_match('/\b(ferro|metal|metalon|tubular|ferragem|aco|estrutura)\b/', $text)) {
                $parts['ferragem'] = true;
            }
            if (preg_match('/(corino|corano|courino|camurca|estofad|tecido|suede|veludo|linho|assento acolchoado)/', $text)) {
                $parts['estofado'] = true;
            }
            if (preg_match('/(madeira|\bmdf\b|pinus|cedr|tampo|tabua|compensado|prateleira)/', $text)) {
                $parts['madeira'] = true;
            }
            // listas ligadas no produto (Escolhas no portal) também contam
            foreach ($family as $m) {
                foreach ((array) ($m->choice_lists ?? []) as $l) {
                    if ($c = $cats->firstWhere('id', (int) ($l['c'] ?? 0))) {
                        $parts[$part($c)] = true;
                        $parts['cat:' . $c->id] = true;
                    }
                }
            }
            if (! $parts) {
                $parts = null;
            }
        }

        $order = ['ferragem' => 0, 'estofado' => 1, 'madeira' => 2, 'outro' => 3];
        $out = [];
        foreach ($cats->sortBy(fn ($c) => $order[$part($c)] * 1000 + $c->position) as $c) {
            $k = $part($c);
            if ($parts !== null && empty($parts[$k]) && empty($parts['cat:' . $c->id])) {
                continue;
            }
            // lista "outro" (ex.: Tampo) só quando o nome dela aparece na peça ou está ligada nela
            if ($parts !== null && $k === 'outro' && empty($parts['cat:' . $c->id])) {
                continue;
            }
            $name = match ($k) { 'ferragem' => 'Cor da ferragem', 'estofado' => 'Estofado', default => $c->name };
            $name = isset($out[$name]) ? $c->name : $name;
            $out[$name] = [
                'key' => Str::slug($name),
                'name' => mb_substr($name, 0, 60),
                'part' => $k,
                'items' => $c->items->map(fn ($it) => [
                    mb_substr($it->material && $k === 'estofado' ? $it->material . ' ' . $it->name : $it->name, 0, 58),
                    $it->hex ?: '#cccccc', (string) $it->material, $it->image ? $it->imageUrl() : null, (float) $it->extra_price,
                    $it->name,
                ])->all(),
            ];
        }

        return array_values($out);
    }

    /** Bolinha das "cores que a loja já fez": a primeira cor do catálogo que aparece no nome. */
    protected function optionDots(array $options, array $groups): array
    {
        $names = [];
        foreach ($groups as $g) {
            foreach ($g['items'] as $it) {
                $names[Str::lower(Str::ascii($it[5] ?? $it[0]))] ??= $it[1];
            }
        }
        uksort($names, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $out = [];
        foreach ($options as $o) {
            $t = Str::lower(Str::ascii($o));
            $dots = [];
            foreach (preg_split('/\s+com\s+|\s+e\s+|\s*·\s*/u', $t) as $piece) {
                foreach ($names as $n => $hex) {
                    if ($n !== '' && preg_match('/\b' . preg_quote($n, '/') . '\b/', $piece)) {
                        $dots[] = $hex;
                        break;
                    }
                }
            }
            $out[$o] = array_slice(array_values(array_unique($dots)), 0, 2);
        }

        return $out;
    }

    public function create(Request $request, int $userId)
    {
        abort_unless(User::whereKey($userId)->exists(), 404);
        $settings = QuoteService::settings($userId);
        $product = $this->product($userId, (int) $request->query('produto'));
        $client = Auth::guard('portal')->user();
        if ($client && (int) $client->user_id !== $userId) {
            $client = null;
        }

        $groups = $this->catalogGroups($userId, $product);
        if ($groups) {
            $settings['colors'] = $groups;
        }
        $options = $this->familyOptions($product);

        return view('portal.custom-quote', [
            'ownerId' => $userId,
            'settings' => $settings,
            'fromCatalog' => (bool) $groups,
            'optionDots' => $groups ? $this->optionDots($options, $groups) : [],
            'enabled' => (bool) $settings['portal_requests'],
            'product' => $product,
            'options' => $options,
            'client' => $client,
            'kind' => $request->query('tipo') === 'reforma' ? 'reforma' : 'produto',
        ]);
    }

    public function store(Request $request, int $userId)
    {
        abort_unless(User::whereKey($userId)->exists(), 404);
        $settings = QuoteService::settings($userId);
        if (!$settings['portal_requests']) {
            return back()->with('error', 'A loja não está recebendo pedidos de orçamento por aqui agora.');
        }
        // Campo escondido que só robô preenche.
        if (filled($request->input('site'))) {
            return redirect()->route('portal.custom-quote.create', ['userId' => $userId])->with('quote_sent', true);
        }

        $client = Auth::guard('portal')->user();
        if ($client && (int) $client->user_id !== $userId) {
            $client = null;
        }

        $data = $request->validate([
            'tipo' => 'required|in:produto,reforma',
            'descricao' => 'required|string|min:5|max:2000',
            'medidas' => 'nullable|string|max:200',
            'cores' => 'nullable|array|max:10',
            'cores.*' => 'nullable|string|max:60',
            'outra_cor' => 'nullable|string|max:120',
            'produto' => 'nullable|integer',
            'fotos' => 'nullable|array|max:8',
            'fotos.*' => 'image|max:12288',
            'nome' => $client ? 'nullable' : 'required|string|max:120',
            'whatsapp' => $client ? 'nullable' : 'required|string|min:8|max:30',
        ], [
            'descricao.required' => 'Conte como é o que você quer.',
            'descricao.min' => 'Conte um pouco mais sobre o que você quer.',
            'nome.required' => 'Coloque o seu nome.',
            'whatsapp.required' => 'Coloque o seu WhatsApp para a loja responder.',
            'fotos.max' => 'Mande no máximo 8 fotos.',
            'fotos.*.image' => 'Cada arquivo precisa ser uma foto.',
            'fotos.*.max' => 'Cada foto pode ter no máximo 12 MB.',
        ]);

        $product = $this->product($userId, (int) ($data['produto'] ?? 0));
        $colors = array_filter(array_map(fn ($v) => trim((string) $v), (array) ($data['cores'] ?? [])));
        if (trim((string) ($data['outra_cor'] ?? '')) !== '') {
            $colors['Outra cor'] = trim($data['outra_cor']);
        }
        $colorText = implode(' · ', array_map(fn ($g, $c) => $g === 'Opção' ? $c : "$g $c", array_keys($colors), $colors));

        $photos = [];
        foreach ((array) $request->file('fotos', []) as $f) {
            if ($path = QuoteService::storePhoto($f, $userId, 'quotes/pedidos')) {
                $photos[] = $path;
            }
        }

        $phone = trim((string) ($data['whatsapp'] ?? '')) ?: $client?->phone;
        $quote = QuoteService::make($userId, [
            'status' => 'pedido',
            'source' => $product ? 'portal_cor' : 'portal',
            'kind' => $data['tipo'],
            'client_id' => $client?->id,
            'contact_name' => $client ? null : trim($data['nome']),
            'contact_phone' => $client ? null : $phone,
            'title' => $product ? mb_substr($product->name . ($colorText ? ' — ' . $colorText : ''), 0, 160) : null,
            'request_text' => trim($data['descricao']),
            'request_photos' => $photos,
            'request_data' => array_filter(['cores' => $colors, 'cor_texto' => $colorText, 'medidas' => trim((string) ($data['medidas'] ?? ''))]),
            'product_id' => $product?->id,
            'items' => [],
        ]);
        $quote->addEvent('pedido', 'Pedido feito pelo portal' . ($photos ? ' com ' . count($photos) . ' foto(s)' : ''));
        $quote->save();
        QuoteService::notifyNewRequest($quote);

        return redirect()->route('portal.custom-quote.create', array_filter(['userId' => $userId]))
            ->with('quote_sent', true)
            ->with('quote_days', $settings['reply_days']);
    }
}
