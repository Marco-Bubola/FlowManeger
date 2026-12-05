@php
    $phBtn = 'inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-semibold transition shadow-sm bg-white/85 dark:bg-slate-900/80 hover:bg-white dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200/70 dark:border-slate-700/70';
    $tones = [
        'emerald' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
        'sky' => 'bg-sky-50 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
        'amber' => 'bg-amber-50 text-amber-800 dark:bg-amber-500/15 dark:text-amber-200',
        'rose' => 'bg-rose-50 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300',
        'slate' => 'bg-slate-100 text-slate-600 dark:bg-slate-700/60 dark:text-slate-300',
    ];
    $abas = [
        'novas' => ['Novas do robô', $counts['nova'] ?? 0, 'bi-stars'],
        'aprovadas' => ['Prontas para postar', $counts['aprovada'] ?? 0, 'bi-check2-circle'],
        'postadas' => ['Postadas', $counts['postada'] ?? 0, 'bi-instagram'],
        'todas' => ['Todas', ($counts->sum() - ($counts['descartada'] ?? 0)), null],
        'descartadas' => ['Descartadas', $counts['descartada'] ?? 0, 'bi-x-circle'],
    ];
    $vazio = [
        'novas' => ['Nenhuma arte nova', 'Quando o robô criar artes no Canva, elas chegam aqui para você aprovar.'],
        'aprovadas' => ['Nada pronto para postar', 'Aprove as artes novas do robô e elas aparecem aqui.'],
        'postadas' => ['Nenhuma postada ainda', 'Depois de postar, toque em "Já postei" para a arte vir para cá.'],
        'todas' => ['Nenhuma arte ainda', 'No robô, abra a página Instagram, marque os produtos e clique em Criar artes no Canva.'],
        'descartadas' => ['Nada descartado', 'As artes que você descartar ficam aqui por um tempo.'],
    ];
@endphp

<div class="w-full px-3 sm:px-6 lg:px-8 pt-3 sm:pt-4 pb-24">
    <script>
        window.igArtes = window.igArtes || function () {
            return {
                aberto: false, lista: [], i: 0, legenda: '', produto: '', x0: null,
                get atual() { return this.lista[this.i] || null; },
                abrir(lista, i, legenda, produto) { this.lista = lista; this.i = i; this.legenda = legenda; this.produto = produto; this.aberto = true; document.documentElement.classList.add('overflow-hidden'); },
                fechar() { this.aberto = false; document.documentElement.classList.remove('overflow-hidden'); },
                ir(d) { if (!this.lista.length) return; this.i = (this.i + d + this.lista.length) % this.lista.length; },
                tecla(e) { if (!this.aberto) return; if (e.key === 'Escape') this.fechar(); if (e.key === 'ArrowRight') this.ir(1); if (e.key === 'ArrowLeft') this.ir(-1); },
                toque(e) { this.x0 = e.changedTouches[0].clientX; },
                soltar(e) { if (this.x0 === null) return; const dx = e.changedTouches[0].clientX - this.x0; this.x0 = null; if (Math.abs(dx) > 50) this.ir(dx < 0 ? 1 : -1); },
                async acao(metodo, status, label) {
                    const a = this.atual; if (!a) return;
                    await this.$wire.call(metodo, a.id);
                    a.status = status; a.statusLabel = label;
                    if (metodo === 'aprovar' || metodo === 'descartar') {
                        const prox = this.lista.findIndex((x, k) => k > this.i && x.status === 'nova');
                        if (prox >= 0) this.i = prox;
                    }
                },
                avisar(message, type = 'success') { window.dispatchEvent(new CustomEvent('notify', { detail: { type, message, duration: 3500 } })); },
                async copiar(texto) {
                    try { await navigator.clipboard.writeText(texto); this.avisar('Legenda copiada.'); }
                    catch (e) { this.avisar('Não deu para copiar. Segure no texto e copie.', 'warning'); }
                },
                async compartilhar() {
                    const a = this.atual; if (!a) return;
                    try { await navigator.clipboard.writeText(this.legenda); } catch (e) {}
                    try {
                        const blob = await (await fetch(a.url)).blob();
                        const file = new File([blob], a.nome, { type: 'image/jpeg' });
                        if (navigator.canShare && navigator.canShare({ files: [file] })) {
                            await navigator.share({ files: [file] });
                            this.avisar('A legenda já está copiada: no Instagram, segure e Colar.');
                            return;
                        }
                    } catch (e) { if (e && e.name === 'AbortError') return; }
                    // Computador: baixa a imagem (a legenda já foi copiada)
                    const l = document.createElement('a'); l.href = a.url; l.download = a.nome; document.body.appendChild(l); l.click(); l.remove();
                    this.avisar('Imagem baixada e legenda copiada.');
                },
            };
        };
    </script>
<div class="space-y-4" x-data="igArtes()" x-on:keydown.window="tecla($event)">
    <x-page-header title="Artes do Instagram" icon="bi-images" section="produtos"
                   subtitle="Posts e stories que o robô cria no Canva, por produto">
        <x-slot:meta>
            @if($counts['nova'] ?? 0)
                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $tones['sky'] }}"><i class="bi bi-stars"></i>{{ $counts['nova'] }} para aprovar</span>
            @endif
            @if($counts['aprovada'] ?? 0)
                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $tones['emerald'] }}"><i class="bi bi-check2-circle"></i>{{ $counts['aprovada'] }} prontas</span>
            @endif
        </x-slot:meta>
        <x-slot:actions>
            <a href="{{ route('instagram.index') }}" wire:navigate class="{{ $phBtn }}" title="Posts feitos"><i class="bi bi-grid-3x3 text-pink-500"></i><span class="hidden sm:inline">Posts</span></a>
            <a href="{{ route('instagram.create') }}" wire:navigate
               class="inline-flex items-center gap-1.5 rounded-xl px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-orange-500 via-pink-600 to-purple-600 shadow-md shadow-pink-500/25 transition whitespace-nowrap"><i class="bi bi-plus-lg"></i><span class="hidden sm:inline">Novo post</span></a>
        </x-slot:actions>
    </x-page-header>

    <div class="iga-tabs" data-testid="iga-tabs">
        @foreach($abas as $key => [$label, $n, $icon])
            @continue($key === 'descartadas' && ! $n && $aba !== 'descartadas')
            <button type="button" wire:click="setAba('{{ $key }}')" class="{{ $aba === $key ? 'on' : '' }}">@if($icon)<i class="bi {{ $icon }}"></i>@endif {{ $label }} <span>{{ $n }}</span></button>
        @endforeach
    </div>

    <div class="iga-filters">
        <label class="iga-search">
            <i class="bi bi-search"></i>
            <input type="search" wire:model.live.debounce.400ms="busca" placeholder="Buscar produto ou código" enterkeyhint="search">
        </label>
        <div class="iga-seg">
            @foreach(['todos' => ['Tudo', 'bi-grid'], 'post' => ['Posts', 'bi-image'], 'story' => ['Stories', 'bi-phone']] as $k => [$l, $i])
                <button type="button" wire:click="setFormato('{{ $k }}')" class="{{ $formato === $k ? 'on' : '' }}"><i class="bi {{ $i }}"></i>{{ $l }}</button>
            @endforeach
        </div>
        @if($filtroProduto)
            <button type="button" wire:click="limparProduto" class="iga-chip"><i class="bi bi-box-seam"></i>{{ \Illuminate\Support\Str::limit($filtroProduto->name, 34) }}<i class="bi bi-x-lg"></i></button>
        @endif
    </div>

    @if($produtos->isEmpty())
        <x-empty-state icon="bi-images" tone="rose" :title="$vazio[$aba][0]" :text="$vazio[$aba][1]" />
    @else
        <div class="space-y-4" data-testid="iga-produtos">
            @foreach($produtos as $p)
                @php
                    $lista = $artes->get($p->id, collect());
                    $novas = $lista->where('status', 'nova')->count();
                    $prontasPost = $lista->where('status', 'aprovada')->where('formato', 'post')->take(10);
                    $dados = $lista->map(fn ($a) => [
                        'id' => $a->id,
                        'url' => $a->url(),
                        'nome' => $a->nomeDownload(),
                        'formato' => $a->formato,
                        'formatoLabel' => $a->formatoLabel(),
                        'papel' => $a->papelLabel(),
                        'variacao' => $a->variation?->variation_value,
                        'status' => $a->status,
                        'statusLabel' => \App\Models\InstagramArte::STATUS[$a->status][0] ?? '',
                        'postar' => route('instagram.create', ['produto' => $p->id, 'artes' => (string) $a->id, 'tipo' => $a->isStory() ? 'story' : 'feed']),
                    ])->values();
                @endphp
                <section class="iga-prod" wire:key="prod{{ $p->id }}-{{ $aba }}-{{ $formato }}">
                    <header class="iga-prod-head">
                        <img src="{{ $p->image_url }}" alt="" loading="lazy" class="iga-prod-img">
                        <div class="min-w-0 flex-1">
                            <b class="iga-prod-name">{{ $p->name }}</b>
                            <small class="iga-prod-meta">
                                @if($p->product_code)<span>{{ $p->product_code }}</span>@endif
                                @php $np = $lista->where('formato', 'post')->count(); $ns = $lista->where('formato', 'story')->count(); @endphp
                                <span>{{ $np }} {{ $np === 1 ? 'post' : 'posts' }}</span>
                                <span>{{ $ns }} {{ $ns === 1 ? 'story' : 'stories' }}</span>
                            </small>
                        </div>
                        <div class="iga-prod-actions">
                            @if($novas)
                                <button type="button" wire:click="aprovarProduto({{ $p->id }})" class="iga-btn is-ok" data-testid="iga-aprovar-todas"><i class="bi bi-check2-all"></i>Aprovar {{ $novas > 1 ? 'as ' . $novas : 'a nova' }}</button>
                            @endif
                            @if($prontasPost->count() > 1)
                                <a href="{{ route('instagram.create', ['produto' => $p->id, 'artes' => $prontasPost->pluck('id')->implode(','), 'tipo' => 'feed']) }}" wire:navigate class="iga-btn is-main"><i class="bi bi-collection"></i>Postar carrossel</a>
                            @endif
                            <button type="button" class="iga-btn" x-on:click="copiar(@js($legendas[$p->id] ?? $p->name))" title="Copiar legenda"><i class="bi bi-clipboard"></i><span>Legenda</span></button>
                        </div>
                    </header>
                    <div class="iga-strip">
                        @foreach($dados as $i => $d)
                            <button type="button" class="iga-thumb {{ $d['formato'] === 'story' ? 'is-story' : '' }} st-{{ $d['status'] }}"
                                    x-on:click="abrir(@js($dados), {{ $i }}, @js($legendas[$p->id] ?? $p->name), @js($p->name))" wire:key="arte{{ $d['id'] }}">
                                <img src="{{ $d['url'] }}" alt="" loading="lazy">
                                <span class="iga-tag">{{ $d['formatoLabel'] }}@if($d['variacao']) · {{ $d['variacao'] }}@elseif($d['formato'] === 'post') · {{ $d['papel'] }}@endif</span>
                                @if($d['status'] === 'nova')<span class="iga-dot" title="Nova"><i class="bi bi-stars"></i></span>@endif
                                @if($d['status'] === 'postada')<span class="iga-dot is-done" title="Postada"><i class="bi bi-check-lg"></i></span>@endif
                            </button>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
        <x-infinite-feed :paginator="$produtos" label="produtos" />
    @endif

    {{-- Visualizador: arte grande, passar com setas ou arrastando, e as ações --}}
    <template x-teleport="body">
        <div x-show="aberto" x-cloak x-transition.opacity class="iga-viewer" x-on:click.self="fechar()" data-testid="iga-viewer">
            <div class="iga-v-box" x-on:touchstart.passive="toque($event)" x-on:touchend.passive="soltar($event)">
                <div class="iga-v-top">
                    <div class="min-w-0">
                        <b class="truncate block" x-text="produto"></b>
                        <small x-text="atual ? (atual.formatoLabel + ' · ' + (atual.variacao || atual.papel) + ' · ' + atual.statusLabel) : ''"></small>
                    </div>
                    <span class="iga-v-count" x-text="(i + 1) + ' de ' + lista.length"></span>
                    <button type="button" class="iga-v-close" x-on:click="fechar()" aria-label="Fechar"><i class="bi bi-x-lg"></i></button>
                </div>
                <div class="iga-v-stage">
                    <button type="button" class="iga-v-nav is-prev" x-show="lista.length > 1" x-on:click="ir(-1)" aria-label="Anterior"><i class="bi bi-chevron-left"></i></button>
                    <img :src="atual?.url" alt="" :class="atual?.formato === 'story' ? 'is-story' : ''">
                    <button type="button" class="iga-v-nav is-next" x-show="lista.length > 1" x-on:click="ir(1)" aria-label="Próxima"><i class="bi bi-chevron-right"></i></button>
                </div>
                <div class="iga-v-actions">
                    <template x-if="atual && (atual.status === 'nova' || atual.status === 'descartada')">
                        <button type="button" class="iga-btn is-ok" x-on:click="acao('aprovar', 'aprovada', 'Aprovada')"><i class="bi bi-check-lg"></i>Aprovar</button>
                    </template>
                    <template x-if="atual && atual.status === 'nova'">
                        <button type="button" class="iga-btn is-danger" x-on:click="acao('descartar', 'descartada', 'Descartada')"><i class="bi bi-x-lg"></i>Descartar</button>
                    </template>
                    <template x-if="atual && atual.status !== 'nova' && atual.status !== 'descartada'">
                        <button type="button" class="iga-btn is-main" x-on:click="compartilhar()"><i class="bi bi-send"></i>Compartilhar</button>
                    </template>
                    <template x-if="atual && atual.status !== 'nova' && atual.status !== 'descartada'">
                        <a :href="atual.postar" class="iga-btn"><i class="bi bi-instagram"></i>Postar pelo app</a>
                    </template>
                    <a :href="atual?.url" :download="atual?.nome" class="iga-btn"><i class="bi bi-download"></i>Baixar</a>
                    <button type="button" class="iga-btn" x-on:click="copiar(legenda)"><i class="bi bi-clipboard"></i>Copiar legenda</button>
                    <template x-if="atual && atual.status === 'aprovada'">
                        <button type="button" class="iga-btn" x-on:click="acao('marcarPostada', 'postada', 'Postada')"><i class="bi bi-check2-circle"></i>Já postei</button>
                    </template>
                    <template x-if="atual && atual.status === 'postada'">
                        <button type="button" class="iga-btn" x-on:click="acao('voltarAprovada', 'aprovada', 'Aprovada')"><i class="bi bi-arrow-counterclockwise"></i>Ainda não postei</button>
                    </template>
                    <template x-if="atual && atual.status === 'descartada'">
                        <button type="button" class="iga-btn is-danger" x-on:click="if (confirm('Apagar esta arte de vez?')) { $wire.excluir(atual.id); fechar(); }"><i class="bi bi-trash3"></i>Apagar</button>
                    </template>
                </div>
            </div>
        </div>
    </template>


    </div>

    <style>
        .iga-tabs { display: flex; gap: .35rem; overflow-x: auto; padding-bottom: .1rem; scrollbar-width: none; }
        .iga-tabs button { flex: none; display: inline-flex; align-items: center; gap: .4rem; padding: .5rem .9rem; border-radius: 999px; font-size: .82rem; font-weight: 700; color: #475569; background: #fff; border: 1px solid #e2e8f0; }
        .iga-tabs button span { min-width: 1.3rem; padding: 0 .35rem; border-radius: 999px; background: #f1f5f9; font-size: .7rem; text-align: center; }
        .iga-tabs button.on { color: #fff; border-color: transparent; background: linear-gradient(135deg, #f58529, #dd2a7b 55%, #8134af); }
        .iga-tabs button.on span { background: rgba(255, 255, 255, .25); }
        .dark .iga-tabs button { background: #0f172a; border-color: #334155; color: #cbd5e1; } .dark .iga-tabs button span { background: #1e293b; }
        .iga-filters { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
        .iga-search { flex: 1 1 16rem; display: flex; align-items: center; gap: .5rem; padding: .55rem .8rem; border-radius: .9rem; background: #fff; border: 1px solid #e2e8f0; color: #94a3b8; }
        .iga-search input { flex: 1; min-width: 0; background: transparent; border: 0; outline: 0; font-size: .9rem; color: #0f172a; }
        .dark .iga-search { background: #0f172a; border-color: #334155; } .dark .iga-search input { color: #f1f5f9; }
        .iga-seg { display: inline-flex; padding: .2rem; border-radius: .9rem; background: #f1f5f9; } .dark .iga-seg { background: #1e293b; }
        .iga-seg button { display: inline-flex; align-items: center; gap: .35rem; padding: .4rem .75rem; border-radius: .7rem; font-size: .8rem; font-weight: 700; color: #64748b; }
        .iga-seg button.on { background: #fff; color: #be185d; box-shadow: 0 1px 3px rgb(0 0 0 / .08); } .dark .iga-seg button.on { background: #0f172a; color: #f9a8d4; }
        .iga-chip { display: inline-flex; align-items: center; gap: .4rem; padding: .45rem .75rem; border-radius: 999px; font-size: .78rem; font-weight: 700; color: #be185d; background: #fdf2f8; }
        .iga-prod { padding: .8rem; border-radius: 1.3rem; background: #fff; border: 1px solid rgb(226 232 240 / .9); box-shadow: 0 10px 30px -22px rgb(79 70 229 / .35); }
        .dark .iga-prod { background: rgb(15 23 42 / .85); border-color: rgb(51 65 85 / .7); }
        .iga-prod-head { display: flex; align-items: center; gap: .7rem; flex-wrap: wrap; margin-bottom: .7rem; }
        .iga-prod-img { width: 2.8rem; height: 2.8rem; border-radius: .7rem; object-fit: cover; background: #f1f5f9; flex: none; }
        .iga-prod-name { display: block; font-size: .92rem; color: #0f172a; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; } .dark .iga-prod-name { color: #f1f5f9; }
        .iga-prod-meta { display: flex; gap: .5rem; font-size: .72rem; color: #64748b; } .iga-prod-meta span + span::before { content: '·'; margin-right: .5rem; }
        .iga-prod-actions { display: flex; flex-wrap: wrap; gap: .35rem; }
        @media (max-width: 639px) { .iga-prod-actions { width: 100%; } .iga-prod-actions > * { flex: 1; justify-content: center; } }
        .iga-btn { display: inline-flex; align-items: center; gap: .35rem; padding: .45rem .75rem; border-radius: .75rem; font-size: .78rem; font-weight: 700; color: #475569; background: #f1f5f9; white-space: nowrap; }
        .iga-btn.is-main { color: #fff; background: linear-gradient(135deg, #f58529, #dd2a7b 55%, #8134af); }
        .iga-btn.is-ok { color: #047857; background: #ecfdf5; }
        .iga-btn.is-danger { color: #e11d48; background: #fff1f2; }
        .dark .iga-btn { background: #1e293b; color: #cbd5e1; } .dark .iga-btn.is-ok { background: rgba(16, 185, 129, .15); color: #6ee7b7; } .dark .iga-btn.is-danger { background: rgba(244, 63, 94, .12); color: #fda4af; } .dark .iga-btn.is-main { color: #fff; background: linear-gradient(135deg, #f58529, #dd2a7b 55%, #8134af); }
        .iga-strip { display: flex; gap: .55rem; overflow-x: auto; padding-bottom: .3rem; scroll-snap-type: x mandatory; align-items: flex-start; }
        .iga-thumb { position: relative; flex: none; width: 9.5rem; aspect-ratio: 4 / 5; border-radius: .9rem; overflow: hidden; background: #f1f5f9; scroll-snap-align: start; outline-offset: 2px; }
        .iga-thumb.is-story { width: 7.6rem; aspect-ratio: 9 / 16; }
        @media (min-width: 1024px) { .iga-thumb { width: 11rem; } .iga-thumb.is-story { width: 8.8rem; } }
        @media (min-width: 2200px) { .iga-thumb { width: 13rem; } .iga-thumb.is-story { width: 10.4rem; } }
        .iga-thumb img { width: 100%; height: 100%; object-fit: cover; transition: transform .25s; }
        .iga-thumb:hover img { transform: scale(1.03); }
        .iga-thumb.st-descartada img { opacity: .45; filter: grayscale(1); }
        .iga-tag { position: absolute; left: .3rem; right: .3rem; bottom: .3rem; padding: .12rem .4rem; border-radius: .45rem; background: rgba(15, 23, 42, .72); color: #fff; font-size: .62rem; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-align: left; }
        .iga-dot { position: absolute; top: .35rem; right: .35rem; width: 1.5rem; height: 1.5rem; display: grid; place-items: center; border-radius: 999px; background: #0ea5e9; color: #fff; font-size: .72rem; box-shadow: 0 2px 6px rgb(0 0 0 / .25); }
        .iga-dot.is-done { background: #db2777; }
        .iga-viewer { position: fixed; inset: 0; z-index: 80; display: grid; place-items: center; background: rgba(2, 6, 23, .86); backdrop-filter: blur(6px); padding: max(.75rem, env(safe-area-inset-top)) .75rem max(.75rem, env(safe-area-inset-bottom)); }
        .iga-v-box { width: min(100%, 34rem); max-height: 100%; overflow-y: auto; display: flex; flex-direction: column; gap: .6rem; }
        .iga-v-top { display: flex; align-items: center; gap: .6rem; color: #fff; }
        .iga-v-top > div { flex: 1; } .iga-v-top b { font-size: .95rem; } .iga-v-top small { font-size: .74rem; color: #cbd5e1; }
        .iga-v-count { font-size: .74rem; color: #cbd5e1; white-space: nowrap; }
        .iga-v-close { width: 2.4rem; height: 2.4rem; border-radius: 999px; background: rgba(255, 255, 255, .12); color: #fff; flex: none; }
        .iga-v-stage { position: relative; flex: 1; min-height: 0; display: grid; place-items: center; }
        .iga-v-stage img { max-width: 100%; max-height: calc(100dvh - 12rem); border-radius: 1rem; object-fit: contain; box-shadow: 0 20px 50px -20px rgb(0 0 0 / .7); }
        .iga-v-nav { position: absolute; top: 50%; transform: translateY(-50%); width: 2.6rem; height: 2.6rem; border-radius: 999px; background: rgba(15, 23, 42, .55); color: #fff; z-index: 1; }
        .iga-v-nav.is-prev { left: .3rem; } .iga-v-nav.is-next { right: .3rem; }
        @media (min-width: 1024px) { .iga-v-nav.is-prev { left: -3.4rem; } .iga-v-nav.is-next { right: -3.4rem; } }
        .iga-v-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: .4rem; }
        .iga-v-actions .iga-btn { padding: .6rem .9rem; font-size: .82rem; }
        @media (max-width: 639px) { .iga-v-actions .iga-btn { flex: 1 1 calc(50% - .4rem); justify-content: center; padding: .55rem .7rem; } .iga-v-stage img { max-height: calc(100dvh - 17rem); } }
    </style>
</div>
