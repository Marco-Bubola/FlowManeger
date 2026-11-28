<?php

namespace App\Http\Controllers;

use App\Mail\ClientPortalAccessMail;
use App\Models\Client;
use App\Models\ClientQuoteRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Notifications\PortalQuoteReceived;
use App\Services\Portal\PortalOrderService;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class ClientPortalController extends Controller
{
    // ─── Entrada pública do portal ─────────────────────────────────────────────

    /**
     * Rota pública /portal — sem autenticação.
     * Autenticados: vão ao dashboard. Convidados: catálogo (cookie) ou login.
     */
    public function portalHome(Request $request)
    {
        if (Auth::guard('portal')->check()) {
            /** @var \App\Models\Client $client */
            $client = Auth::guard('portal')->user();
            return redirect()->route($client->needsPortalOnboarding() ? 'portal.profile' : 'portal.dashboard');
        }

        $ownerId = $request->cookie('portal_store');
        if ($ownerId) {
            return redirect()->route('portal.catalog', ['userId' => $ownerId]);
        }

        return redirect()->route('portal.login');
    }

    // ─── Login / Logout ────────────────────────────────────────────────────────

    public function showLogin(Request $request)
    {
        if (Auth::guard('portal')->check()) {
            /** @var \App\Models\Client $client */
            $client = Auth::guard('portal')->user();

            return redirect()->route($client->needsPortalOnboarding() ? 'portal.profile' : 'portal.dashboard');
        }

        // Salva intenção de redirecionar ao carrinho após login
        if ($request->query('redirect') === 'cart') {
            $request->session()->put('portal_intended', 'cart');
        } elseif (self::catalogPath($request->query('redirect'))) {
            $request->session()->put('portal_intended', self::catalogPath($request->query('redirect')));
        }

        // Link da loja (?loja=ID): o login já abre com a logo e as cores dela.
        $loja = (int) $request->query('loja');
        if ($loja && ! $request->has('previa') && \App\Models\User::whereKey($loja)->exists()) {
            cookie()->queue('portal_store', (string) $loja, 60 * 24 * 30);
        }

        return view('portal.login');
    }

    public function redirectToGoogle(Request $request)
    {
        config(['services.google.redirect' => config('services.google_portal.redirect')]);

        if (Auth::guard('portal')->check() && $request->boolean('connect')) {
            $request->session()->put('portal_google_connect_client_id', Auth::guard('portal')->id());
        }

        return Socialite::driver('google')->redirect();
    }

    public function handleGoogleCallback()
    {
        try {
            config(['services.google.redirect' => config('services.google_portal.redirect')]);

            $googleUser = Socialite::driver('google')->user();

            $linkClientId = request()->session()->pull('portal_google_connect_client_id');

            if ($linkClientId) {
                $client = Client::portalQuery()->find($linkClientId);

                if (! $client) {
                    return redirect()->route('portal.profile')
                        ->with('error', 'Nao foi possivel localizar o cliente para conectar o Google.');
                }

                $conflictingClient = Client::portalQuery()
                    ->where('google_id', $googleUser->getId())
                    ->whereKeyNot($client->id)
                    ->first();

                if ($conflictingClient) {
                    return redirect()->route('portal.profile')
                        ->with('error', 'Esta conta Google ja esta conectada a outro cliente.');
                }

                $client->forceFill([
                    'google_id' => $googleUser->getId(),
                    'google_avatar' => $googleUser->getAvatar(),
                    'email' => $client->email ?: $googleUser->getEmail(),
                ])->save();

                return redirect()->route('portal.profile')
                    ->with('success', 'Conta Google conectada com sucesso ao portal.');
            }

            $client = Client::portalQuery()
                ->where('google_id', $googleUser->getId())
                ->where('portal_active', true)
                ->first();

            if (! $client) {
                $matchingClients = Client::portalQuery()
                    ->where('email', $googleUser->getEmail())
                    ->where('portal_active', true)
                    ->get();

                if ($matchingClients->count() > 1) {
                    return redirect()->route('portal.login')
                        ->with('error', 'Este e-mail do Google esta vinculado a mais de um portal. Entre com o login exclusivo enviado pelo vendedor.');
                }

                $client = $matchingClients->first();
            }

            if (! $client) {
                return redirect()->route('portal.login')
                    ->with('error', 'Nao encontramos um cliente vinculado a este e-mail do Google.');
            }

            if (! $client->portal_active) {
                return redirect()->route('portal.login')
                    ->with('error', 'Seu acesso ao portal esta desativado. Fale com o vendedor.');
            }

            if (blank($client->email) || strtolower((string) $client->email) !== strtolower((string) $googleUser->getEmail())) {
                return redirect()->route('portal.login')
                    ->with('error', 'O e-mail do Google nao corresponde ao e-mail cadastrado do cliente.');
            }

            $client->update([
                'google_id' => $googleUser->getId(),
                'google_avatar' => $googleUser->getAvatar(),
                'portal_last_login_at' => now(),
            ]);

            Auth::guard('portal')->login($client, true);
            request()->session()->regenerate();

            return $this->redirectAfterPortalLogin(request(), $client);
        } catch (\Throwable $exception) {
            return redirect()->route('portal.login')
                ->with('error', 'Nao foi possivel entrar com Google no portal.');
        }
    }

    public function showForgotPassword()
    {
        return view('portal.forgot-password');
    }

    public function sendResetLink(Request $request)
    {
        $request->validate([
            'login' => ['required', 'string', 'max:255'],
        ]);

        $client = Client::portalQuery()
            ->where('portal_login', $request->string('login')->toString())
            ->where('portal_active', true)
            ->first();

        if (! $client || blank($client->email)) {
            return back()->withErrors([
                'login' => 'Nao encontramos um portal ativo com este login.',
            ])->withInput($request->only('login'));
        }

        $plainToken = $this->issuePortalResetToken($client);
        $client->sendPasswordResetNotification($plainToken);

        return back()->with('success', 'Enviamos o link de redefinicao para o e-mail cadastrado deste portal.');
    }

    public function showResetPassword(Request $request, string $token)
    {
        $client = Client::portalQuery()
            ->where('portal_login', $request->string('login')->toString())
            ->first();

        return view('portal.reset-password', [
            'token' => $token,
            'login' => $request->string('login')->toString(),
            'clientName' => $client?->name,
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $client = Client::portalQuery()
            ->where('portal_login', $request->string('login')->toString())
            ->where('portal_active', true)
            ->first();

        if (! $client || ! $this->hasValidPortalResetToken($client, $request->string('token')->toString())) {
            return back()
                ->withInput($request->only('login'))
                ->withErrors(['login' => 'Este link de redefinicao e invalido ou expirou.']);
        }

        $client->forceFill([
            'portal_password' => Hash::make($request->string('password')->toString()),
            'portal_force_password_change' => false,
            'portal_token' => null,
            'portal_token_expires_at' => null,
        ])->save();

        if ($client->hasRequiredPortalProfileData() && blank($client->portal_profile_completed_at)) {
            $client->forceFill([
                'portal_profile_completed_at' => now(),
            ])->save();
        }

        event(new PasswordReset($client));

        return redirect()->route('portal.login')->with('success', 'Senha redefinida com sucesso. Faça login no portal.');
    }

    public function login(Request $request)
    {
        $request->validate([
            'login'    => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        // Rate limiting: máx 5 tentativas por IP em 60s
        $throttleKey = 'portal-login:' . $request->ip() . ':' . Str::lower($request->string('login')->toString());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()->withErrors([
                'login' => "Muitas tentativas. Tente novamente em {$seconds} segundos.",
            ])->withInput($request->only('login'));
        }

        $login = trim($request->string('login')->toString());

        // Aceita o login do portal ou o e-mail. O mesmo e-mail pode existir em
        // mais de uma loja: vale o cadastro cuja senha confere, preferindo a
        // loja do link que o cliente abriu.
        $storeId = (int) $request->cookie('portal_store');
        $client = Client::portalQuery()
            ->where('portal_active', true)
            ->where(fn ($q) => $q->where('portal_login', $login)
                ->when(str_contains($login, '@'), fn ($q) => $q->orWhere('email', $login)))
            ->get()
            ->sortByDesc(fn ($c) => (int) $c->user_id === $storeId)
            ->first(fn ($c) => $c->portal_password && Hash::check($request->password, $c->portal_password));

        if (! $client) {
            RateLimiter::hit($throttleKey, 60);
            return back()->withErrors([
                'login' => 'Login ou senha invalidos.',
            ])->withInput($request->only('login'));
        }

        RateLimiter::clear($throttleKey);
        Auth::guard('portal')->login($client, (bool) $request->remember);
        $client->update(['portal_last_login_at' => now()]);
        $request->session()->regenerate();

        // Salva cookie para catálogo público (30 dias)
        cookie()->queue('portal_store', (string) $client->user_id, 60 * 24 * 30);

        return $this->redirectAfterPortalLogin($request, $client);
    }

    /** Volta ao carrinho quando o login veio dele; o cadastro pendente é pedido antes. */
    private function redirectAfterPortalLogin(Request $request, Client $client)
    {
        $intended = $request->session()->pull('portal_intended');

        if ($client->needsPortalOnboarding()) {
            if ($intended === 'cart') {
                $request->session()->put('portal_intended', 'cart');
            }

            return redirect()->route('portal.profile');
        }
        if (is_string($intended) && self::catalogPath($intended)) {
            return redirect(self::catalogPath($intended));
        }

        return $intended === 'cart'
            ? redirect()->route('portal.quotes.create')
            : redirect()->route('portal.dashboard');
    }

    /** Só caminhos do próprio catálogo (ex.: voltar ao produto para avaliar). */
    private static function catalogPath($path): ?string
    {
        return is_string($path) && preg_match('~^/portal/catalogo/\d+(/[\w\-/]*)?(#[\w-]+)?$~', $path) ? $path : null;
    }

    /** Cliente do portal avalia o produto (1 a 5 estrelas e comentário). */
    public function storeReview(Request $request, int $userId, int $product)
    {
        /** @var Client $client */
        $client = Auth::guard('portal')->user();
        $item = Product::withoutGlobalScope('team_visibility')->where('user_id', $userId)->whereIn('status', ['active', 'ativo'])->find($product);
        abort_unless($item && \App\Services\Portal\ReviewService::ready(), 404);
        if ((int) $client->user_id !== $userId) {
            return back()->with('error', 'Só clientes desta loja podem avaliar.');
        }
        $data = $request->validate([
            'rating'  => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:600'],
        ], ['rating.required' => 'Escolha de 1 a 5 estrelas.']);
        \App\Services\Portal\ReviewService::save($client, $item, (int) $data['rating'], $data['comment'] ?? null);

        return redirect()->to(self::productUrl($item) . '#avaliacoes')->with('success', 'Obrigado pela avaliação!');
    }

    /** Vendas do cliente logado no portal (sem usuário da loja na sessão). */
    private function portalSales(Client $client)
    {
        return Sale::withoutGlobalScope('team_visibility')->where('client_id', $client->id);
    }

    // ─── Cadastro pelo próprio cliente ─────────────────────────────────────────

    public function showRegister(Request $request)
    {
        $storeId = (int) ($request->query('loja') ?: $request->cookie('portal_store'));
        $store = $storeId ? \App\Models\User::select('id', 'name')->find($storeId) : null;

        if (! $store) {
            return redirect()->route('portal.login')
                ->with('error', 'Abra o link do catálogo enviado pela loja para criar sua conta.');
        }

        if ($request->query('redirect') === 'cart') {
            $request->session()->put('portal_intended', 'cart');
        }

        return view('portal.register', compact('store'));
    }

    public function register(Request $request)
    {
        $storeId = (int) ($request->input('loja') ?: $request->cookie('portal_store'));
        $store = $storeId ? \App\Models\User::select('id', 'name')->find($storeId) : null;

        if (! $store) {
            return redirect()->route('portal.login')
                ->with('error', 'Abra o link do catálogo enviado pela loja para criar sua conta.');
        }

        $throttleKey = 'portal-register:' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            return back()->withErrors(['email' => 'Muitas tentativas. Tente de novo em alguns minutos.'])->withInput();
        }
        RateLimiter::hit($throttleKey, 600);

        $request->merge(['phone' => $this->normalizePhone($request->input('phone'))]);

        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:120'],
            'phone'    => ['required', 'regex:/^\d{10,11}$/'],
            'email'    => ['required', 'email', 'max:180'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'privacy'  => ['accepted'],
        ], [
            'phone.regex' => 'Informe o celular com DDD.',
            'privacy.accepted' => 'Para criar a conta, marque que leu os Termos e a Política de privacidade.',
        ]);

        $email = Str::lower(trim($validated['email']));

        // Um cadastro que a loja já tem não é assumido por quem só sabe o e-mail.
        $exists = Client::portalQuery()->where('user_id', $store->id)->where('email', $email)->exists();
        if ($exists) {
            return back()->withErrors([
                'email' => 'Esse e-mail já tem cadastro nesta loja. Entre com sua senha ou peça o acesso à loja.',
            ])->withInput($request->except('password', 'password_confirmation'));
        }

        $client = Client::create([
            'user_id'         => $store->id,
            'name'            => trim($validated['name']),
            'email'           => $email,
            'phone'           => $this->formatPhoneForStorage($validated['phone']),
            'portal_password' => Hash::make($validated['password']),
            'portal_active'   => true,
            'source'          => 'site',
        ]);
        if (\Illuminate\Support\Facades\Schema::hasColumn('clients', 'privacy_accepted_at')) {
            $client->forceFill(['privacy_accepted_at' => now()])->save();
        }
        \App\Services\Portal\Rewards::welcome($client);

        Auth::guard('portal')->login($client, true);
        $client->update(['portal_last_login_at' => now()]);
        $request->session()->regenerate();
        cookie()->queue('portal_store', (string) $store->id, 60 * 24 * 30);

        return $this->redirectAfterPortalLogin($request, $client)
            ->with('success', 'Conta criada! Complete seus dados de entrega para finalizar o pedido.');
    }

    public function logout(Request $request)
    {
        Auth::guard('portal')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('portal.login')->with('success', 'Você saiu do portal com segurança.');
    }

    // ─── Portal Pages ───────────────────────────────────────────────────────────

    public function dashboard()
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();

        $totalSales    = $this->portalSales($client)->count();
        $totalPaid     = $this->portalSales($client)->with('payments')->get()->sum(fn ($s) => $s->total_paid);
        $pendingSales  = $this->portalSales($client)->whereIn('status', ['pending', 'pendente', 'orcamento'])->count();
        $recentSales   = $this->portalSales($client)->with(['saleItems.product' => fn ($q) => $q->withoutGlobalScope('team_visibility')])
            ->where('client_id', $client->id)
            ->latest()
            ->limit(5)
            ->get();
        $recentQuotes  = ClientQuoteRequest::where('client_id', $client->id)
            ->latest()
            ->limit(3)
            ->get();

        $store = User::select('id', 'name', 'phone')->find($client->user_id);
        $openOrders = ClientQuoteRequest::where('client_id', $client->id)->whereIn('status', ['pending', 'reviewing', 'quoted'])->count();

        return view('portal.dashboard', compact(
            'client', 'totalSales', 'totalPaid', 'pendingSales', 'recentSales', 'recentQuotes', 'store', 'openOrders'
        ));
    }

    public function sales()
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();

        $sales = $this->portalSales($client)
            ->with(['saleItems.product' => fn ($q) => $q->withoutGlobalScope('team_visibility'), 'payments'])
            ->latest()
            ->paginate(12);

        // KPI aggregates (all client sales, not just this page)
        $allSales = $this->portalSales($client);
        $kpiTotal      = (clone $allSales)->count();
        $kpiTotalValue = (clone $allSales)->sum('total_price');
        $kpiPending    = (clone $allSales)->whereIn('status', ['pendente', 'pending', 'orcamento'])->count();
        $kpiPaid       = $this->portalSales($client)->with('payments')
            ->get()
            ->sum(fn($s) => $s->total_paid);

        $store = User::select('id', 'name', 'phone')->find($client->user_id);

        return view('portal.sales', compact(
            'client', 'sales', 'store',
            'kpiTotal', 'kpiTotalValue', 'kpiPending', 'kpiPaid'
        ));
    }

    public function products()
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();

        // O catálogo do cliente logado é o mesmo catálogo da loja (mesma tela e busca).
        return redirect()->route('portal.catalog', array_filter([
            'userId'   => $client->user_id,
            'search'   => request('search'),
            'category' => request('category'),
        ]));
    }

    public function quotes()
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();

        $filter = in_array(request('status'), ['open', 'confirmed', 'rejected'], true) ? request('status') : '';

        $base = ClientQuoteRequest::where('client_id', $client->id);
        $counts = [
            ''          => (clone $base)->count(),
            'open'      => (clone $base)->whereIn('status', ['pending', 'reviewing', 'quoted'])->count(),
            'confirmed' => (clone $base)->where('status', 'approved')->count(),
            'rejected'  => (clone $base)->where('status', 'rejected')->count(),
        ];

        $quotes = (clone $base)
            ->with(['sale' => fn ($q) => $q->with(['saleItems', 'payments'])])
            ->when($filter === 'open', fn ($q) => $q->whereIn('status', ['pending', 'reviewing', 'quoted']))
            ->when($filter === 'confirmed', fn ($q) => $q->where('status', 'approved'))
            ->when($filter === 'rejected', fn ($q) => $q->where('status', 'rejected'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $products = $this->portalProductsFor($client, $quotes->getCollection());
        $orders = app(PortalOrderService::class);
        $store = User::select('id', 'name', 'phone')->find($client->user_id);
        $otherSales = $this->portalSales($client)->whereNull('portal_quote_id')->count();

        // Orçamentos sob medida e de reforma (área Orçamentos do app): o cliente vê e aprova pelo link.
        $customQuotes = \Illuminate\Support\Facades\Schema::hasTable('quotes')
            ? \App\Models\Quote::where('client_id', $client->id)->where('user_id', $client->user_id)->orderByRaw("CASE status WHEN 'enviado' THEN 0 ELSE 1 END")->orderByDesc('updated_at')->limit(50)->get()
            : collect();
        $ver = request('ver') === 'orcamentos' ? 'orcamentos' : 'pedidos';

        return view('portal.quotes.index', compact('client', 'quotes', 'products', 'orders', 'store', 'filter', 'counts', 'otherSales', 'customQuotes', 'ver'));
    }

    /** Produtos dos pedidos (sem o escopo da equipe, só da loja do cliente), por id. */
    private function portalProductsFor(Client $client, $quotes)
    {
        $ids = $quotes->flatMap(fn ($q) => collect($q->items ?? [])->pluck('product_id')
            ->merge($q->sale?->saleItems?->pluck('product_id') ?? []))
            ->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return Product::withoutGlobalScope('team_visibility')
            ->where('user_id', $client->user_id)
            ->whereIn('id', $ids)
            ->with('images')
            ->get()
            ->keyBy('id');
    }

    public function createQuote()
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();

        $products = Product::withoutGlobalScope('team_visibility')
            ->where('user_id', $client->user_id)
            ->availableForSale()
            ->whereIn('status', ['active', 'ativo'])
            ->topOfFamily()
            ->with(['category', 'images', 'activePromotion'])
            ->orderBy('name')
            ->get();

        // Determina produtos frequentes deste cliente (top 10 mais pedidos)
        $frequentIds = ClientQuoteRequest::where('client_id', $client->id)
            ->get()
            ->flatMap(fn($q) => collect($q->items ?? [])->pluck('product_id'))
            ->countBy()
            ->sortDesc()
            ->keys()
            ->take(10)
            ->toArray();

        $store = User::select('id', 'name', 'phone')->find($client->user_id);

        $paySettings = \App\Models\PaymentSetting::for((int) $client->user_id);
        \App\Services\Portal\SiteStats::hit(request(), (int) $client->user_id, 'carrinho');

        return view('portal.quotes.create', compact('client', 'products', 'frequentIds', 'store', 'paySettings'));
    }

    // ─── Catálogo Público (sem autenticação) ────────────────────────────────────

    public function publicCatalog(Request $request, ?string $userId = null)
    {
        // Determina qual loja mostrar: parâmetro URL > cookie > query string
        $ownerId = $userId
            ?? $request->query('owner')
            ?? $request->cookie('portal_store');

        if (! $ownerId) {
            return redirect()->route('portal.login')->with('info', 'Acesse o catálogo pelo link compartilhado pelo vendedor.');
        }

        $ownerId   = (int) $ownerId;
        // Links antigos (?produto=ID, ex.: avisos do WhatsApp) vão para a página do produto.
        if ($request->integer('produto') > 0) {
            return redirect()->route('portal.product', ['userId' => $ownerId, 'product' => $request->integer('produto')]);
        }
        // Lembra a loja para o cadastro e o login de quem chegou pelo link.
        cookie()->queue('portal_store', (string) $ownerId, 60 * 24 * 30);
        $search    = $request->query('search', '');
        $category  = $request->query('category', '');
        $onlyOffers = $request->boolean('ofertas');
        // Coleção da vitrine (?colecao=slug): só os produtos escolhidos pela loja.
        $collection = \App\Services\Portal\StorefrontService::collectionBySlug($ownerId, (string) $request->query('colecao', ''));

        $query = Product::withoutGlobalScope('team_visibility')
            ->where('user_id', $ownerId)
            ->availableForSale()
            ->whereIn('status', ['active', 'ativo'])
            ->topOfFamily(); // de cada grupo de variações, só a mais cara com estoque

        // Seção "Ofertas" no topo: produtos com promoção valendo agora.
        $offers = (clone $query)
            ->whereHas('promotions', fn ($q) => $q->current())
            ->with(['category', 'activePromotion', 'images'])
            ->get()
            ->filter(fn ($p) => $p->livePromotion())
            ->sortByDesc(fn ($p) => $p->livePromotion()->discount_percent)
            ->values();

        if ($onlyOffers) {
            $query->whereHas('promotions', fn ($q) => $q->current());
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($category) {
            $query->where('category_id', $category);
        }

        $collectionRoots = $collection ? $collection->rootIds() : [];
        if ($collection) {
            $collectionRoots ? $query->whereIn(\DB::raw('COALESCE(parent_id, id)'), $collectionRoots) : $query->whereRaw('1 = 0');
        }

        $sort = in_array($request->query('ordem'), ['menor', 'maior', 'novos', 'nome', 'vendidos'], true)
            ? $request->query('ordem')
            : '';
        // Automação: a ordem que a loja escolheu para a lista (a coleção mantém a dela).
        if ($sort === '' && ! $collection && ! $request->has('ordem')) {
            $sort = \App\Services\Portal\HomeLayout::autoFor($ownerId)['sort'];
        }

        match ($sort) {
            'menor' => $query->orderBy('price_sale'),
            'maior' => $query->orderByDesc('price_sale'),
            'novos' => $query->orderByDesc('id'),
            'nome'  => $query->orderBy('name'),
            // Mais vendidos nos últimos 90 dias (a família inteira conta).
            'vendidos' => $query->orderByRaw('(SELECT COALESCE(SUM(si.quantity), 0) FROM sale_items si JOIN products sp ON sp.id = si.product_id WHERE COALESCE(sp.parent_id, sp.id) = COALESCE(products.parent_id, products.id) AND si.created_at >= ?) DESC', [now()->subDays(90)]),
            default => $collectionRoots
                // Coleção: na ordem que a loja montou.
                ? $query->orderByRaw('CASE COALESCE(parent_id, id) ' . implode(' ', array_map(fn ($i) => 'WHEN ' . (int) $collectionRoots[$i] . ' THEN ' . $i, array_keys($collectionRoots))) . ' ELSE ' . count($collectionRoots) . ' END')
                : $query->orderByDesc('updated_at'),
        };
        $query->orderByDesc('id'); // desempate: a rolagem infinita não repete nem pula produto

        $products   = $query->with(['category', 'activePromotion', 'images'])->paginate(30)->withQueryString();

        // Rolagem infinita: as páginas seguintes vêm só com os cards e os dados deles.
        if ($request->boolean('frag')) {
            $items = [];
            $html = '';
            foreach ($products as $p) {
                $items[$p->id] = self::cardInfo($p);
                $html .= view('portal.partials.ml-card', ['d' => $items[$p->id]])->render();
            }
            $next = $products->hasMorePages() ? $products->appends('frag', null)->nextPageUrl() : null;

            return response()->json(['html' => $html, 'items' => (object) $items, 'next' => $next]);
        }

        // Tudo que está à venda (com estoque): contagens e conferência do carrinho.
        $stockMap = self::stockMap($ownerId);
        // Contagem por categoria só do que aparece (uma variação por grupo).
        $countByCategory = Product::withoutGlobalScope('team_visibility')
            ->where('user_id', $ownerId)
            ->availableForSale()
            ->whereIn('status', ['active', 'ativo'])
            ->topOfFamily()
            ->pluck('category_id')
            ->countBy();

        // Só categorias que têm produto com estoque, para os atalhos do topo.
        $categories = Category::where('user_id', $ownerId)->whereIn('id_category', $countByCategory->keys())->orderBy('name')->get();

        $store = \App\Models\User::select('id', 'name', 'phone', 'location')->find($ownerId);

        // Vitrine: banners, destaques e coleções (montados em Promoções › Vitrine do catálogo).
        $front = \App\Services\Portal\StorefrontService::class;
        $banners = $front::banners($ownerId);
        $settings = $front::settings($ownerId);
        // Prévia de tema (o dono vendo pela Vitrine, sem aplicar) ou a data da automação: banner, aviso e título do tema.
        if ($pv = \App\Services\Portal\HomeLayout::override($ownerId)) {
            $theme = \App\Services\Portal\HomeLayout::THEMES[$pv[0]];
            $kind = \App\Services\Promotions\StoreKind::for($ownerId);
            $settings = $settings ? clone $settings : new \App\Models\PortalSetting(['user_id' => $ownerId]);
            if ($theme['featured']) {
                $settings->featured_title = $theme['featured'];
            }
            if ($pv[2] && $theme['notice']) {
                $settings->notice_text = $theme['notice'][$kind === 'moveis' ? 1 : 0];
                $settings->notice_active = true;
            }
            if ($pv[1] && ($data = \App\Services\Portal\HomeLayout::bannerData($ownerId, $pv[0], $kind))) {
                $fake = new \App\Models\PortalBanner($data);
                $fake->id = 0;
                $hero = ($banners['hero'] ?? collect())->reject(fn ($b) => ($b->design['tpl'] ?? null) === ($data['design']['tpl'] ?? '-'));
                $banners = collect($banners)->put('hero', $hero->prepend($fake)->values());
            }
        }
        $isHome = $products->currentPage() === 1 && ! $search && ! $category && ! $onlyOffers && ! $collection;
        $auto = \App\Services\Portal\HomeLayout::autoFor($ownerId);
        $featuredIds = (array) ($settings?->featured_ids ?? []);
        // Automação: a fileira de destaques se completa sozinha (guardado por 3 horas).
        if ($isHome && $auto['featured'] !== '' && count($featuredIds) < 15) {
            $fill = \Illuminate\Support\Facades\Cache::remember("portal-featured-{$ownerId}-{$auto['featured']}", now()->addHours(3),
                fn () => $front::ruleRoots($ownerId, $auto['featured'], [], 30));
            $featuredIds = array_slice(array_values(array_unique(array_merge(array_map('intval', $featuredIds), $fill))), 0, 15);
        }
        // Automação: categoria nova ganha a sua coleção (confere a cada 6 horas).
        if ($isHome && $auto['cats']) {
            \Illuminate\Support\Facades\Cache::remember("portal-cats-auto-{$ownerId}", now()->addHours(6), fn () => $front::createCategoryCollections($ownerId) + 1);
        }
        $featured = $isHome && ($settings || $featuredIds) ? $front::productsFor($ownerId, $featuredIds, 15) : collect();
        $collections = $isHome ? $front::collections($ownerId) : collect();

        if ($products->currentPage() === 1) {
            \App\Services\Portal\SiteStats::hit($request, $ownerId, $isHome ? 'inicio' : 'catalogo');
        }

        return view('portal.catalog', compact('products', 'categories', 'search', 'category', 'ownerId', 'offers', 'onlyOffers', 'sort', 'store', 'stockMap', 'countByCategory',
            'collection', 'banners', 'settings', 'isHome', 'featured', 'collections'));
    }

    /** Calcular frete: CEP + valor dos produtos (para o frete grátis acima de). */
    public function shippingQuote(Request $request, int $userId)
    {
        $data = $request->validate(['cep' => ['required', 'string', 'max:12'], 'valor' => ['nullable', 'numeric', 'min:0', 'max:9999999']]);
        $q = \App\Services\Portal\ShippingService::quote($userId, $data['cep'], (float) ($data['valor'] ?? 0));
        unset($q['base']);

        return response()->json($q);
    }

    /**
     * Vistos recentemente: o aparelho guarda os ids (localStorage) e pede aqui os cards
     * atualizados (preço, promoção, estoque), na mesma ordem. Só o que ainda está à venda.
     */
    public function recentlyViewed(Request $request, int $userId)
    {
        $ids = collect(explode(',', (string) $request->query('ids')))
            ->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0)->unique()->take(20)->values();
        if ($ids->isEmpty()) {
            return response()->json(['html' => '', 'items' => (object) []]);
        }
        $found = Product::withoutGlobalScope('team_visibility')
            ->where('user_id', $userId)
            ->availableForSale()
            ->whereIn('status', ['active', 'ativo'])
            ->whereIn('id', $ids)
            ->with(['category', 'activePromotion', 'images'])
            ->get()->keyBy('id');

        $items = [];
        $html = '';
        foreach ($ids as $id) {
            if (! $found->has($id)) {
                continue;
            }
            $items[$id] = self::cardInfo($found[$id]);
            $html .= view('portal.partials.ml-card', ['d' => $items[$id]])->render();
        }

        return response()->json(['html' => $html, 'items' => (object) $items]);
    }

    /** Endereço da página do produto no portal (com o nome no fim, para o link ficar legível). */
    public static function productUrl(Product $p): string
    {
        return route('portal.product', ['userId' => $p->user_id, 'product' => $p->id, 'slug' => Str::slug($p->name) ?: null]);
    }

    /** Quantas unidades o cliente pode pôr no carrinho de cada produto à venda (teto 10: não expõe o estoque real). */
    private static function stockMap(int $ownerId): \Illuminate\Support\Collection
    {
        return Product::withoutGlobalScope('team_visibility')
            ->where('user_id', $ownerId)
            ->availableForSale()
            ->whereIn('status', ['active', 'ativo'])
            ->get(['id', 'stock_quantity', 'made_to_order'])
            ->mapWithKeys(fn ($p) => [$p->id => $p->made_to_order ? 10 : min((int) $p->stock_quantity, 10)]);
    }

    /**
     * Página própria do produto: fotos, preço, escolha da variação (tamanho, cor...),
     * descrição, características e produtos relacionados. Produto sem estoque ainda abre,
     * como "Esgotado", para o cliente salvar nos favoritos e ser avisado.
     */
    /** Páginas da loja (Sobre nós, Trocas e devoluções, Entrega), escritas na Vitrine › Identidade. */
    public function storePage(int $userId, string $page)
    {
        $store = \App\Models\User::find($userId);
        $id = \App\Services\Portal\StoreIdentity::for($userId);
        $text = \App\Services\Portal\StoreIdentity::pageText($id, $page);
        if (! $store || ! $text) {
            return redirect()->route('portal.catalog', ['userId' => $userId]);
        }

        return view('portal.store-page', [
            'ownerId' => $userId, 'store' => $store, 'page' => $page, 'text' => $text, 'identity' => $id,
            'pageInfo' => \App\Services\Portal\StoreIdentity::allPages()[$page],
        ]);
    }

    /** Monte seu kit: o cliente escolhe o tipo, os produtos e os enfeites (sem login; pedir pede conta). */
    public function kitBuilder(Request $request, int $userId)
    {
        $store = User::find($userId);
        if (! $store || ! \App\Services\Portal\KitService::enabled($userId)) {
            return redirect()->route('portal.catalog', ['userId' => $userId]);
        }
        cookie()->queue('portal_store', (string) $userId, 60 * 24 * 30);
        $K = \App\Services\Portal\KitService::class;
        $types = $K::types($userId)->map(fn ($t) => [
            'id' => $t->id, 'name' => $t->name, 'desc' => (string) $t->description, 'style' => $t->style,
            'look' => $K::style($t->style), 'img' => $K::imageUrl($t->image), 'base' => (float) $t->base_price,
            'min' => (int) $t->min_items, 'max' => (int) $t->max_items, 'cats' => array_map('intval', (array) ($t->category_ids ?? [])),
            'options' => $K::options($t), 'photos' => (int) $t->setting('photos', 0), 'date' => (bool) $t->setting('date', true),
        ])->values();
        $extras = $K::extras($userId)->map(fn ($e) => [
            'id' => $e->id, 'name' => $e->name, 'group' => $e->group, 'desc' => (string) $e->description,
            'price' => (float) $e->price, 'max' => max(1, (int) $e->max_qty), 'img' => $K::imageUrl($e->image),
        ])->values();
        $products = $K::products($userId);
        $catIds = collect($products)->pluck('cat')->filter()->unique();
        $cats = \App\Models\Category::where('user_id', $userId)->whereIn('id_category', $catIds)->orderBy('name')->get(['id_category', 'name'])
            ->map(fn ($c) => ['id' => (int) $c->id_category, 'name' => $c->name])->values();

        $client = Auth::guard('portal')->user();
        $own = $client && (int) $client->user_id === $userId;
        $pay = \App\Models\PaymentSetting::for($userId);
        $online = $pay && $pay->enabled;
        $methods = $pay?->methods() ?? [];
        $checkout = [
            'methods' => $methods,
            'manual' => $methods === [] || $pay->allow_manual,
            'pickup' => $online && $pay->pickup_enabled,
            'deliver' => $online && $pay->delivery_enabled,
            'fee' => $online && $pay->delivery_enabled ? (float) $pay->delivery_fee : 0,
            'ship' => $own && $online && $pay->delivery_enabled && $client->cep ? \App\Services\Portal\ShippingService::quote($userId, $client->cep, 0, $pay) : null,
            'hasCpf' => $own && strlen(preg_replace('/\D+/', '', (string) $client->cpf_cnpj)) >= 11,
            'hasAddress' => $own && $client->hasRequiredPortalProfileData(),
        ];

        \App\Services\Portal\SiteStats::hit($request, $userId, 'kit');

        return view('portal.kit-builder', [
            'ownerId' => $userId, 'store' => $store, 'types' => $types, 'extras' => $extras, 'products' => $products, 'cats' => $cats,
            'groups' => $K::GROUPS, 'cards' => $K::CARD_STYLES, 'occasions' => $K::OCCASIONS, 'checkout' => $checkout, 'client' => $own ? $client : null, 'otherStore' => $client && ! $own,
            'start' => ['tipo' => $request->integer('tipo') ?: null, 'produto' => $request->integer('produto') ?: null],
        ]);
    }

    /** Pedido do kit montado: confere tudo no servidor e segue o mesmo caminho do carrinho. */
    public function storeKit(Request $request, int $userId)
    {
        $client = Auth::guard('portal')->user();
        if ((int) $client->user_id !== $userId) {
            return back()->withErrors(['kit' => 'Sua conta é de outra loja. Entre com a conta desta loja para pedir o kit.']);
        }
        $in = $request->validate([
            'kit.type' => ['required', 'integer'],
            'kit.products' => ['required', 'array'],
            'kit.products.*' => ['integer', 'min:0', 'max:20'],
            'kit.extras' => ['nullable', 'array'],
            'kit.extras.*' => ['integer', 'min:0', 'max:99'],
            'kit.message' => ['nullable', 'string', 'max:300'],
            'kit.to' => ['nullable', 'string', 'max:60'],
            'kit.from' => ['nullable', 'string', 'max:60'],
            'kit.options' => ['nullable', 'array'],
            'kit.options.*' => ['nullable', 'integer', 'min:0', 'max:20'],
            'kit.card' => ['nullable', 'string', 'max:20'],
            'kit.occasion' => ['nullable', 'string', 'max:20'],
            'kit.date' => ['nullable', 'date'],
            'kit.recipient' => ['nullable', 'string', 'max:80'],
            'kit.gift' => ['nullable', 'boolean'],
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['image', 'max:8192'],
        ], [
            'photos.*.image' => 'Envie só fotos (JPG, PNG ou WEBP).',
            'photos.*.max' => 'Cada foto pode ter até 8 MB.',
        ]);
        $built = \App\Services\Portal\KitService::build($userId, $in['kit']);
        if (! $built['ok']) {
            return back()->withErrors(['kit' => $built['message']]);
        }
        $allowed = (int) (\App\Models\PortalKitType::find($built['kit']['type_id'] ?? 0)?->setting('photos', 0) ?? 0);
        $built['kit']['photos'] = collect($request->file('photos', []))->take($allowed)
            ->map(fn ($f) => $f->store('portal-kits/fotos/' . $userId, 'public'))->values()->all();
        $request->merge(['items' => array_map(fn ($i) => ['product_id' => $i['product_id'], 'quantity' => $i['quantity'], 'notes' => $i['notes']], $built['items']), 'extra_items' => null, 'coupon_code' => null]);
        $this->pendingKit = $built['kit'];

        return $this->storeQuote($request);
    }

    /** Kit montado que o próximo storeQuote grava no pedido. */
    private ?array $pendingKit = null;

    public function productPage(Request $request, int $userId, int $product, ?string $slug = null)
    {
        $base = fn () => Product::withoutGlobalScope('team_visibility')
            ->where('user_id', $userId)
            ->whereIn('status', ['active', 'ativo']);

        $item = $base()->with(['category', 'activePromotion', 'images'])->find($product);
        if (! $item) {
            return redirect()->route('portal.catalog', ['userId' => $userId]);
        }
        cookie()->queue('portal_store', (string) $userId, 60 * 24 * 30);

        // Família de variações: as opções que o cliente escolhe na página.
        $family = collect([$item]);
        if ($item->hasVariations()) {
            $rootId = $item->parent_id ?? $item->id;
            $family = $base()
                ->where(fn ($q) => $q->where('id', $rootId)->orWhere('parent_id', $rootId))
                ->with(['category', 'activePromotion', 'images'])
                ->orderByDesc('is_variation_parent')->orderBy('variation_sort')->orderBy('id')
                ->get();
        }
        $isBuyable = fn (Product $p) => $p->made_to_order || (int) $p->stock_quantity > 0;
        $label = fn (Product $p) => trim((string) $p->variation_value) ?: 'Padrão';
        // O principal sem nome de opção e sem estoque é só o "agrupador": não vira opção.
        $family = $family->reject(fn ($p) => $p->is_variation_parent && trim((string) $p->variation_value) === '' && ! $isBuyable($p))->values();
        // Variações que só diferem no custo ou no código (ex.: "R$ 64,00", da regra do upload) não viram opção.
        $labels = $family->map($label);
        $choosable = $family->count() > 1
            && $labels->unique()->count() === $labels->count()
            && $labels->every(fn ($l) => ! preg_match('/^(R\$\s*)?[\d.,]+$/u', $l));
        if (! $choosable) {
            $family = collect([$item]);
        } elseif (! $family->contains('id', $item->id)) {
            $item = $family->first($isBuyable) ?? $family->first();
        }
        // Abriu numa variação esgotada e há outra à venda: começa pela que dá para comprar.
        if (! $isBuyable($item) && ($other = $family->first($isBuyable))) {
            $item = $other;
        }

        $all = $family->mapWithKeys(fn ($p) => [$p->id => self::cardInfo($p) + ['buyable' => $isBuyable($p), 'opt' => $choosable ? $label($p) : null]]);
        $minPrice = (float) $family->min('price_sale');

        // Relacionados: da mesma categoria e de preço parecido; completa com outros da loja.
        $shelf = fn () => $base()->availableForSale()->topOfFamily()
            ->whereRaw('COALESCE(parent_id, id) != ?', [$item->parent_id ?? $item->id])
            ->with(['category', 'activePromotion', 'images']);
        $price = (float) $item->price_sale;
        $related = $item->category_id
            ? $shelf()->where('category_id', $item->category_id)
                ->orderByRaw('ABS(price_sale - ?)', [$price])->orderByDesc('id')
                ->limit(12)->get()
            : collect();
        if ($related->count() < 6) {
            $more = $shelf()->whereNotIn('id', $related->pluck('id'))
                ->orderByRaw('ABS(price_sale - ?)', [$price])->orderByDesc('id')
                ->limit(12 - $related->count())->get();
            $related = $related->concat($more);
        }
        foreach ($related as $r) {
            $all[$r->id] = self::cardInfo($r);
        }

        // Avaliações e compre junto
        $rv = \App\Services\Portal\ReviewService::class;
        $rootId = (int) ($item->parent_id ?: $item->id);
        $reviews = $rv::ready() ? $rv::list($userId, $rootId) : collect();
        $portalClient = Auth::guard('portal')->user();
        $myReview = $portalClient && $rv::ready() ? \App\Models\PortalReview::where('product_id', $rootId)->where('client_id', $portalClient->id)->first() : null;
        $together = $item->price_sale > 0 ? $rv::boughtTogether($item) : collect();
        foreach ($together as $t) {
            $all[$t->id] ??= self::cardInfo($t);
        }

        $store = \App\Models\User::select('id', 'name', 'phone', 'location')->find($userId);
        $stockMap = self::stockMap($userId);
        $attribute = $choosable ? ($family->pluck('variation_attribute')->filter()->first() ?: 'Opção') : null;

        \App\Services\Portal\SiteStats::hit($request, $userId, 'produto', $item->id);

        return view('portal.product', [
            'ownerId' => $userId,
            'item' => $item,
            'family' => $choosable ? $family : collect(),
            'attribute' => $attribute,
            'all' => $all,
            'related' => $related,
            'store' => $store,
            'stockMap' => $stockMap,
            'minPrice' => $minPrice,
            'shipOn' => \App\Services\Portal\ShippingService::deliveryOn(\App\Models\PaymentSetting::for($userId)),
            'reviews' => $reviews,
            'rating' => $rv::summary($userId, $rootId),
            'hist' => $reviews->isNotEmpty() ? $rv::histogram($userId, $rootId) : [],
            'myReview' => $myReview,
            'canReview' => $portalClient && (int) $portalClient->user_id === $userId,
            'together' => $together,
            // Página especial do produto (o dono logado vê a salva mesmo desligada com ?previa=1).
            'special' => $special = \App\Services\Portal\ProductPageService::for($userId, $rootId,
                $request->boolean('previa') && (int) Auth::guard('web')->id() === $userId),
            'variants' => \App\Services\Portal\ProductPageService::variantsFor($userId, $special),
            // Escolhas do catálogo de estofados e cores (cor da ferragem, estofado...)
            'choices' => \App\Services\Choices\ChoiceService::forProduct($item),
            // Cada variação pode ter as suas ("Cor à escolha" com cor do ferro, estofado...): troca ao escolher a variação.
            'choicesBy' => $choosable
                ? $family->mapWithKeys(fn ($v) => [$v->id => \App\Services\Choices\ChoiceService::forProduct($v)])->all()
                : [],
        ]);
    }

    /**
     * Foto do produto em JPG (fundo branco, até 1200px) para a prévia do link no
     * WhatsApp. Fica guardada em storage/app/public/og; sem GD, manda a foto original.
     */
    public function previewImage(int $userId, int $product)
    {
        $p = Product::withoutGlobalScope('team_visibility')->where('user_id', $userId)->findOrFail($product);
        $src = $p->image && $p->image !== 'product-placeholder.png' ? storage_path('app/public/products/' . $p->image) : null;
        if (! $src || ! is_file($src)) {
            $first = $p->all_images[0] ?? null;
            abort_unless($first, 404);

            return redirect()->away($first);
        }

        $out = storage_path('app/public/og/' . $p->id . '-' . filemtime($src) . '.jpg');
        if (! is_file($out)) {
            $data = @file_get_contents($src);
            $img = $data !== false && function_exists('imagecreatefromstring') ? @imagecreatefromstring($data) : false;
            if (! $img) {
                return response()->file($src, ['Cache-Control' => 'public, max-age=86400']);
            }
            $w = imagesx($img);
            $h = imagesy($img);
            $scale = min(1, 1200 / max($w, $h));
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $canvas = imagecreatetruecolor($nw, $nh);
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
            imagecopyresampled($canvas, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            @mkdir(dirname($out), 0775, true);
            foreach (glob(storage_path('app/public/og/' . $p->id . '-*.jpg')) ?: [] as $old) {
                @unlink($old);
            }
            imagejpeg($canvas, $out, 85);
            imagedestroy($img);
            imagedestroy($canvas);
        }

        return response()->file($out, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=86400']);
    }

    /**
     * Linha do pedido do portal. Produto com escolhas (estofado, cor da ferragem):
     * confere no servidor e soma o valor a mais no preço. Ao editar um pedido, o
     * que já estava escolhido continua. Devolve o texto do erro se faltar escolher.
     */
    /** Escolhas do item do pedido para a linha da venda (se a coluna já existe). */
    public static function saleChoices(array $item): array
    {
        return ! empty($item['choices']) && \App\Services\Choices\ChoiceService::ready()
            ? ['choices' => mb_substr((string) $item['choices'], 0, 255)] : [];
    }

    public static function portalLine(Product $product, array $item, array $prevItems = []): array|string
    {
        $line = [
            'product_id' => $product->id,
            'name'       => $product->name,
            'quantity'   => (int) $item['quantity'],
            'notes'      => $item['notes'] ?? '',
            'price_ref'  => $product->currentSalePrice(),
        ];
        $cs = \App\Services\Choices\ChoiceService::class;
        if (! $cs::forProduct($product)) {
            return $line;
        }
        $picked = $item['choices'] ?? null;
        if (! is_array($picked) || ! $picked) {
            $prev = collect($prevItems)->first(fn ($p) => (int) ($p['product_id'] ?? 0) === $product->id && ! empty($p['options']));
            $picked = $prev ? collect($prev['options'])->mapWithKeys(fn ($o) => [(int) ($o['c'] ?? 0) => (int) ($o['i'] ?? 0)])->all() : [];
        }
        $r = $cs::resolve($product, $picked);
        if (! $r['ok']) {
            return 'Escolha ' . mb_strtolower(implode(' e ', $r['missing'])) . ' de "' . $product->name . '" na página do produto.';
        }

        return array_merge($line, [
            'price_ref' => round($line['price_ref'] + $r['extra'], 2),
            'options'   => $r['options'],
            'choices'   => $r['text'],
        ]);
    }

    /**
     * Dados de um produto para o card, a ficha e o carrinho do catálogo público.
     */
    public static function cardInfo(Product $p): array
    {
        $promo = $p->livePromotion();
        $imgs = $p->all_images;
        $price = $promo ? (float) $promo->promo_price : (float) $p->price_sale;
        $endsIn = null;
        if ($promo && $promo->ends_at) {
            $hours = now()->diffInHours($promo->ends_at, false);
            $endsIn = $hours < 24 ? 'Termina hoje' : 'Termina em ' . (int) ceil($hours / 24) . ' dias';
        }
        $name = $p->variation_value && ! str_contains(mb_strtolower($p->name), mb_strtolower($p->variation_value))
            ? $p->name . ' · ' . $p->variation_value
            : $p->name;

        return [
            'id'      => $p->id,
            'url'     => self::productUrl($p),
            'name'    => $name,
            'price'   => $price,
            'old'     => $promo ? (float) $promo->original_price : null,
            'pct'     => $promo ? (int) $promo->discount_percent : null,
            'ends'    => $endsIn,
            'stock'   => $p->made_to_order ? 10 : min((int) $p->stock_quantity, 10), // teto: o cliente não vê o estoque real
            'order'   => $p->madeToOrderLabel(), // "Sob encomenda · pronto em 7 dias"
            'img'     => $imgs[0] ?? null,
            'imgs'    => $imgs,
            'cat'     => $p->category?->name,
            'desc'    => trim((string) $p->description),
            'brand'   => $p->brand,
            'model'   => $p->model,
            'code'    => $p->product_code,
            'new'     => \App\Services\Portal\HomeLayout::isNew($p),
            'rate'    => ($r = \App\Services\Portal\ReviewService::summary((int) $p->user_id, (int) ($p->parent_id ?: $p->id))) ? $r['avg'] : null,
            'rates'   => $r['n'] ?? 0,
            // Desconto no Pix e pontos (Vitrine › Pix e pontos).
            'pix'     => \App\Services\Portal\Rewards::for((int) $p->user_id)['pix_card'] ? \App\Services\Portal\Rewards::pixPrice((int) $p->user_id, $price) : null,
            'pts'     => \App\Services\Portal\Rewards::on((int) $p->user_id) ? \App\Services\Portal\Rewards::earnFor((int) $p->user_id, $price) : 0,
            'specs'   => collect($p->specs ?? [])->filter(fn ($s) => ($s['n'] ?? '') !== '' && ($s['v'] ?? '') !== '')->values()->all(),
            'ch'      => \App\Services\Choices\ChoiceService::has($p), // estofado, cor da ferragem...: escolhe na página
        ];
    }

    /** Carrinho: confere o cupom digitado e devolve a regra para o desconto aparecer na hora. */
    public function checkCoupon(Request $request)
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();
        $data = $request->validate([
            'code'     => ['required', 'string', 'max:40'],
            'subtotal' => ['required', 'numeric', 'min:0'],
        ]);
        $coupon = \App\Models\PortalCoupon::findFor((int) $client->user_id, $data['code']);
        if (! $coupon) {
            return response()->json(['ok' => false, 'message' => 'Cupom não encontrado. Confira o código.']);
        }
        $check = $coupon->check((float) $data['subtotal'], (int) $client->id);

        return response()->json($check + [
            'code' => $coupon->code,
            'kind' => $coupon->kind,
            'value' => (float) $coupon->value,
            'min' => $coupon->min_total ? (float) $coupon->min_total : null,
        ]);
    }

    public function storeQuote(Request $request)
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();

        $validated = $request->validate([
            'items'               => ['nullable', 'array'],
            'items.*.product_id'  => ['required_with:items', 'integer', 'exists:products,id'],
            'items.*.quantity'    => ['required_with:items', 'integer', 'min:1'],
            'items.*.notes'       => ['nullable', 'string', 'max:255'],
            'items.*.choices'     => ['nullable', 'array', 'max:10'],
            'items.*.choices.*'   => ['integer'],
            'extra_items'         => ['nullable', 'array'],
            'extra_items.*.desc'  => ['required_with:extra_items', 'string', 'max:255'],
            'extra_items.*.qty'   => ['required_with:extra_items', 'integer', 'min:1'],
            'client_notes'        => ['nullable', 'string', 'max:1000'],
            'payment_preference'  => ['nullable', 'string', 'in:pix,dinheiro,credito,debito,boleto,outro'],
            'checkout'            => ['nullable', 'in:pix,cartao,boleto,manual'],
            'delivery_method'     => ['nullable', 'in:retirada,entrega'],
            'coupon_code'         => ['nullable', 'string', 'max:40'],
            'use_points'          => ['nullable', 'boolean'],
        ]);

        if (empty($validated['items']) && empty($validated['extra_items'])) {
            return back()->withErrors(['items' => 'Adicione pelo menos um produto ou item ao orçamento.']);
        }

        // Pagamento online (Mercado Pago) e entrega, quando a loja ligou.
        $paySettings = \App\Models\PaymentSetting::for((int) $client->user_id);
        $method = $validated['checkout'] ?? null;
        $payNow = $paySettings && in_array($method, $paySettings->methods(), true);
        if (! $payNow && $paySettings?->onlineReady() && ! $paySettings->allow_manual) {
            return back()->withErrors(['checkout' => 'Esta loja recebe os pedidos com pagamento pelo site. Escolha Pix, cartão ou boleto.']);
        }
        $delivery = $validated['delivery_method'] ?? null;
        if ($paySettings && $paySettings->enabled) {
            $delivery = $delivery === 'entrega' && $paySettings->delivery_enabled ? 'entrega' : ($paySettings->pickup_enabled ? 'retirada' : ($paySettings->delivery_enabled ? 'entrega' : null));
        } else {
            $delivery = null;
        }
        if ($payNow) {
            if (! empty($validated['extra_items'])) {
                return back()->withErrors(['checkout' => 'Itens descritos à mão precisam de orçamento da loja. Use "Combinar com a loja".']);
            }
            if (strlen(preg_replace('/\D+/', '', (string) $client->cpf_cnpj)) < 11) {
                return back()->withErrors(['checkout' => 'Para pagar pelo site, cadastre seu CPF em Meus dados.']);
            }
            if ($method === 'boleto' && ! $client->hasRequiredPortalProfileData()) {
                return back()->withErrors(['checkout' => 'Para pagar com boleto, complete seu endereço em Meus dados.']);
            }
        }
        if ($delivery === 'entrega' && ! $client->hasRequiredPortalProfileData()) {
            return back()->withErrors(['checkout' => 'Para entrega, complete seu endereço em Meus dados.']);
        }

        // Enrich items with product name (snapshot so name changes don't affect history)
        $items = [];
        foreach ($validated['items'] ?? [] as $item) {
            $product = Product::withoutGlobalScope('team_visibility')
                ->where('id', $item['product_id'])
                ->where('user_id', $client->user_id)
                ->first();
            if ($product) {
                $line = self::portalLine($product, $item);
                if (is_string($line)) {
                    return back()->withErrors(['items' => $line]);
                }
                $items[] = $line;
            }
        }

        // Cupom: conferido de novo aqui, sobre os preços do servidor.
        $couponCode = null;
        $discount = null;
        if (filled($validated['coupon_code'] ?? null)) {
            $subtotal = collect($items)->sum(fn ($i) => (float) $i['price_ref'] * $i['quantity']);
            $coupon = \App\Models\PortalCoupon::findFor((int) $client->user_id, $validated['coupon_code']);
            $check = $coupon ? $coupon->check($subtotal, (int) $client->id) : ['ok' => false, 'message' => 'Cupom não encontrado. Confira o código.'];
            if (! $check['ok']) {
                return back()->withErrors(['coupon' => $check['message']]);
            }
            $couponCode = $coupon->code;
            $discount = $check['discount'];
        }

        // Frete por CEP: pelo CEP do cadastro e o valor dos produtos com desconto.
        $deliveryFee = null;
        if ($delivery === 'entrega') {
            $productsTotal = collect($items)->sum(fn ($i) => (float) $i['price_ref'] * $i['quantity']) - (float) $discount + (float) ($this->pendingKit['total'] ?? 0);
            $ship = \App\Services\Portal\ShippingService::quote((int) $client->user_id, $client->cep, max(0, $productsTotal), $paySettings);
            if (! $ship['ok']) {
                return back()->withErrors(['checkout' => $ship['message']]);
            }
            $deliveryFee = $ship['fee'];
        }

        // Pontos de fidelidade: conferidos aqui, sobre os produtos com o cupom (o frete não entra).
        $pointsUsed = null;
        $pointsOff = null;
        if (! empty($validated['use_points'])) {
            $base = collect($items)->sum(fn ($i) => (float) $i['price_ref'] * $i['quantity']) - (float) $discount + (float) ($this->pendingKit['total'] ?? 0);
            [$pts, $off] = \App\Services\Portal\Rewards::usable($client, max(0, $base));
            if ($pts > 0) {
                [$pointsUsed, $pointsOff] = [$pts, $off];
            }
        }
        // Desconto do Pix (guardado no pedido, para não mudar se a loja trocar a % depois).
        $prefPix = $payNow ? $method === 'pix' : ($validated['payment_preference'] ?? null) === 'pix';
        $pixPct = \App\Services\Portal\Rewards::for((int) $client->user_id)['pix'];

        $extraItems = [];
        foreach ($validated['extra_items'] ?? [] as $ei) {
            $extraItems[] = [
                'description' => $ei['desc'],
                'quantity'    => (int) $ei['qty'],
            ];
        }

        $quote = ClientQuoteRequest::create([
            'client_id'          => $client->id,
            'user_id'            => $client->user_id,
            'status'             => 'pending',
            'items'              => $items,
            'extra_items'        => $extraItems ?: null,
            'client_notes'       => $validated['client_notes'] ?? null,
            'payment_preference' => $payNow ? ['pix' => 'pix', 'cartao' => 'credito', 'boleto' => 'boleto'][$method] : ($validated['payment_preference'] ?? null),
            'payment_status'     => $payNow ? 'pending' : null,
            'delivery_method'    => $delivery,
            'coupon_code'        => $couponCode,
            'discount'           => $discount,
            'points_used'        => $pointsUsed,
            'points_discount'    => $pointsOff,
            // O desconto do Pix vale para o Pix pelo site e, sem pagamento online, para quem escolheu Pix.
            'pix_pct'            => $pixPct > 0 && ($payNow ? true : $prefPix) ? $pixPct : null,
            'kit'                => $this->pendingKit,
            'delivery_fee'       => $delivery === 'entrega' ? $deliveryFee : ($delivery ? 0 : null),
            'shipping_address'   => $delivery === 'entrega' ? [
                'name' => $client->name, 'phone' => $client->phone, 'cpf' => $client->cpf_cnpj,
                'cep' => $client->cep, 'street' => $client->street, 'number' => $client->number,
                'complement' => $client->complement, 'neighborhood' => $client->neighborhood,
                'city' => $client->city, 'state' => $client->state, 'text' => $client->formattedPortalAddress(),
            ] : null,
        ]);

        // Carrinho abandonado: o carrinho guardado vira pedido (conta como recuperado se teve lembrete).
        \App\Services\Portal\CartRecovery::ordered($quote);
        \App\Services\Portal\Rewards::spend($quote);

        // Pagamento pelo site: a loja é avisada quando o pagamento for aprovado.
        if ($payNow) {
            return redirect()->route('portal.quotes.pay', [$quote, 'metodo' => $method]);
        }

        // Notificar o admin (dono da conta) sobre o novo orçamento do portal
        $owner = User::find($client->user_id);
        if ($owner) {
            $owner->notify(new PortalQuoteReceived($quote));
        }

        return redirect()->route('portal.quotes.show', $quote)
            ->with('success', 'Orçamento enviado com sucesso! Aguarde a resposta do vendedor.');
    }

    public function showQuote(ClientQuoteRequest $quote)
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();

        abort_if((int) $quote->client_id !== (int) $client->id, 403);

        $quote->load(['sale' => fn ($q) => $q->with(['saleItems', 'payments'])]);
        $sale = $quote->sale;
        $isNew = $quote->has_unseen_update;
        $quote->markSeenByClient();

        $orders = app(PortalOrderService::class);
        $products = $this->portalProductsFor($client, collect([$quote]));
        $store = User::select('id', 'name', 'phone')->find($client->user_id);
        $paySettings = \App\Models\PaymentSetting::for((int) $client->user_id);

        return view('portal.quotes.show', compact('client', 'quote', 'sale', 'isNew', 'orders', 'products', 'store', 'paySettings'));
    }

    public function respondToQuote(Request $request, ClientQuoteRequest $quote)
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();

        abort_if((int) $quote->client_id !== (int) $client->id, 403);

        $validated = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
        ]);

        abort_unless($quote->status === 'quoted', 422, 'Somente orçamentos respondidos podem ser aprovados ou recusados.');

        // A resposta é do próprio cliente: não vira "novidade" para ele.
        $quote->update(['status' => $validated['status'], 'client_seen_status' => $validated['status']]);

        if ($validated['status'] === 'approved') {
            return back()->with('success', 'Orçamento aceito! Nosso time confirmará em breve.');
        }

        return back()->with('success', 'Orçamento recusado. Caso deseje, entre em contato conosco.');
    }

    public function editQuote(ClientQuoteRequest $quote)
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();

        abort_if($quote->client_id !== $client->id, 403);
        abort_unless($quote->can_edit, 403, 'Este orçamento não pode mais ser editado.');
        if ($quote->kit) {
            return redirect()->route('portal.quotes.show', $quote)->withErrors(['kit' => 'O kit montado não muda por aqui. Exclua o pedido e monte de novo, ou fale com a loja.']);
        }

        $products = Product::withoutGlobalScope('team_visibility')
            ->where('user_id', $client->user_id)
            ->availableForSale()
            ->whereIn('status', ['active', 'ativo'])
            ->with(['category', 'images', 'activePromotion'])
            ->orderBy('name')
            ->get();

        $store = User::select('id', 'name', 'phone')->find($client->user_id);

        return view('portal.quotes.edit', compact('client', 'quote', 'products', 'store'));
    }

    public function updateQuote(Request $request, ClientQuoteRequest $quote)
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();

        abort_if($quote->client_id !== $client->id, 403);
        abort_unless($quote->can_edit && ! $quote->kit, 422, 'Este orçamento não pode mais ser editado.');

        $validated = $request->validate([
            'items'               => ['nullable', 'array'],
            'items.*.product_id'  => ['required_with:items', 'integer', 'exists:products,id'],
            'items.*.quantity'    => ['required_with:items', 'integer', 'min:1'],
            'items.*.notes'       => ['nullable', 'string', 'max:255'],
            'items.*.choices'     => ['nullable', 'array', 'max:10'],
            'items.*.choices.*'   => ['integer'],
            'extra_items'         => ['nullable', 'array'],
            'extra_items.*.desc'  => ['required_with:extra_items', 'string', 'max:255'],
            'extra_items.*.qty'   => ['required_with:extra_items', 'integer', 'min:1'],
            'client_notes'        => ['nullable', 'string', 'max:1000'],
        ]);

        if (empty($validated['items']) && empty($validated['extra_items'])) {
            return back()->withErrors(['items' => 'Adicione pelo menos um produto ou item ao orçamento.']);
        }

        $items = [];
        foreach ($validated['items'] ?? [] as $item) {
            $product = Product::withoutGlobalScope('team_visibility')
                ->where('id', $item['product_id'])
                ->where('user_id', $client->user_id)
                ->first();
            if ($product) {
                $line = self::portalLine($product, $item, (array) ($quote->items ?? []));
                if (is_string($line)) {
                    return back()->withErrors(['items' => $line]);
                }
                $items[] = $line;
            }
        }

        $extraItems = [];
        foreach ($validated['extra_items'] ?? [] as $ei) {
            $extraItems[] = [
                'description' => $ei['desc'],
                'quantity'    => (int) $ei['qty'],
            ];
        }

        // Cupom do pedido: o desconto acompanha os itens novos (sem o mínimo, sai do pedido).
        $discount = null;
        $couponCode = $quote->coupon_code;
        if ($couponCode) {
            $coupon = \App\Models\PortalCoupon::findFor((int) $client->user_id, $couponCode);
            $subtotal = collect($items)->sum(fn ($i) => (float) $i['price_ref'] * $i['quantity']);
            if ($coupon && (! $coupon->min_total || $subtotal + 0.009 >= (float) $coupon->min_total)) {
                $discount = $coupon->discountFor($subtotal);
            } else {
                $couponCode = null;
            }
        }

        // Entrega: o frete grátis acima de um valor acompanha os itens novos.
        $deliveryFee = $quote->delivery_fee;
        if ($quote->delivery_method === 'entrega') {
            $cep = $quote->shipping_address['cep'] ?? $client->cep;
            $productsTotal = collect($items)->sum(fn ($i) => (float) $i['price_ref'] * $i['quantity']) - (float) $discount;
            $ship = \App\Services\Portal\ShippingService::quote((int) $client->user_id, $cep, max(0, $productsTotal));
            if ($ship['ok']) {
                $deliveryFee = $ship['fee'];
            }
        }

        $quote->update([
            'items'        => $items,
            'extra_items'  => $extraItems ?: null,
            'client_notes' => $validated['client_notes'] ?? null,
            'coupon_code'  => $couponCode,
            'discount'     => $discount,
            'delivery_fee' => $deliveryFee,
        ]);

        return redirect()->route('portal.quotes.show', $quote)
            ->with('success', 'Orçamento atualizado com sucesso!');
    }

    public function destroyQuote(ClientQuoteRequest $quote)
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();

        abort_if($quote->client_id !== $client->id, 403);
        abort_unless($quote->can_edit, 422, 'Este orçamento não pode mais ser excluído.');

        $quote->delete();

        return redirect()->route('portal.quotes')
            ->with('success', 'Orçamento excluído com sucesso.');
    }

    public function profile()
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();
        $requiresOnboarding = $client->needsPortalOnboarding();
        $requiresPasswordSetup = (bool) $client->portal_force_password_change;
        $requiresProfileCompletion = ! $client->hasRequiredPortalProfileData();
        if (request('volta') === 'carrinho') {
            session()->put('portal_intended', 'cart'); // salvar volta para o carrinho
        }

        $store = User::select('id', 'name', 'phone')->find($client->user_id);

        return view('portal.profile', compact('client', 'requiresOnboarding', 'requiresPasswordSetup', 'requiresProfileCompletion', 'store'));
    }

    public function updateProfile(Request $request)
    {
        /** @var \App\Models\Client $client */
        $client = Auth::guard('portal')->user();

        $requiresPasswordSetup = (bool) $client->portal_force_password_change;
        $requiresProfileCompletion = ! $client->hasRequiredPortalProfileData();

        $request->merge([
            'phone' => $this->normalizePhone($request->input('phone')),
            'cpf_cnpj' => $this->normalizeDigits($request->input('cpf_cnpj')),
            'cep' => $this->normalizeCep($request->input('cep')),
        ]);

        $validated = $request->validate([
            'phone'        => [$requiresProfileCompletion ? 'required' : 'nullable', 'regex:/^\d{10,11}$/'],
            'cpf_cnpj'     => [$requiresProfileCompletion ? 'required' : 'nullable', 'regex:/^(\d{11}|\d{14})$/'],
            'cep'          => [$requiresProfileCompletion ? 'required' : 'nullable', 'regex:/^\d{8}$/'],
            'street'       => [$requiresProfileCompletion ? 'required' : 'nullable', 'string', 'max:180'],
            'number'       => [$requiresProfileCompletion ? 'required' : 'nullable', 'string', 'max:20'],
            'complement'   => ['nullable', 'string', 'max:120'],
            'neighborhood' => [$requiresProfileCompletion ? 'required' : 'nullable', 'string', 'max:120'],
            'city'         => [$requiresProfileCompletion ? 'required' : 'nullable', 'string', 'max:120'],
            'state'        => [$requiresProfileCompletion ? 'required' : 'nullable', 'string', 'size:2'],
            'birth_date'   => ['nullable', 'date', 'before:today'],
            'company'      => ['nullable', 'string', 'max:150'],
            'portal_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($requiresPasswordSetup) {
            $request->validate([
                'new_password'     => ['required', 'string', 'min:8', 'confirmed'],
            ]);
            $validated['portal_password'] = Hash::make($request->new_password);
            $validated['portal_force_password_change'] = false;
        } elseif ($request->filled('new_password')) {
            $request->validate([
                'current_password' => ['required'],
                'new_password'     => ['required', 'string', 'min:8', 'confirmed'],
            ]);

            if (! Hash::check($request->current_password, $client->portal_password)) {
                return back()->withErrors(['current_password' => 'Senha atual incorreta.']);
            }

            $validated['portal_password'] = Hash::make($request->new_password);
        }

        $validated['state'] = isset($validated['state']) ? strtoupper((string) $validated['state']) : null;
        $validated['phone'] = $this->formatPhoneForStorage($validated['phone'] ?? null);
        $validated['cpf_cnpj'] = $this->formatDocumentForStorage($validated['cpf_cnpj'] ?? null);
        $validated['cep'] = $this->formatCepForStorage($validated['cep'] ?? null);
        $validated['address'] = $this->buildAddressFromProfileData($validated);

        $client->fill($validated);

        if ($client->hasRequiredPortalProfileData()) {
            $client->portal_profile_completed_at = now();
        }

        $client->save();

        if (! $client->needsPortalOnboarding() && $request->session()->get('portal_intended') === 'cart') {
            $request->session()->forget('portal_intended');

            return redirect()->route('portal.quotes.create')
                ->with('success', 'Cadastro completo! Agora é só conferir e enviar seu pedido.');
        }

        return back()->with('success', ($requiresPasswordSetup || $requiresProfileCompletion) ? 'Cadastro inicial concluido com sucesso! Agora seu acesso esta liberado.' : 'Perfil atualizado com sucesso!');
    }

    // ─── Admin Actions ──────────────────────────────────────────────────────────

    public function accessPage(Client $client)
    {
        $this->assertCanManageClient($client);
        $this->ensurePortalLogin($client);

        return view('clients.portal-access', compact('client'));
    }

    /** Gera credenciais e envia e-mail de acesso ao portal para o cliente */
    public function sendAccess(Request $request, Client $client)
    {
        $this->assertCanManageClient($client);

        $this->ensurePortalLogin($client);

        $plainPassword = Str::upper(Str::random(4)) . random_int(10, 99) . Str::lower(Str::random(2));
        $client->update($this->buildPortalAccessPayload($plainPassword));

        if (filled($client->email)) {
            try {
                Mail::to($client->email)->send(new ClientPortalAccessMail($client, $plainPassword));
                $message = 'Acesso ao portal enviado para ' . e($client->email) . '.';
            } catch (\Exception $e) {
                $message = 'O e-mail nao pode ser enviado agora. A senha temporaria foi gerada para copia manual.';
            }
        } else {
            $message = 'Cliente sem e-mail. O acesso foi criado normalmente e pode ser enviado manualmente por WhatsApp ou outro canal.';
        }

        $whatsAppMessage = $this->buildPortalAccessMessage($client, $plainPassword);

        return redirect()->route('clients.portal.access', $client)
            ->with('portal_access_sent', new HtmlString($message))
            ->with('portal_access_context', 'password')
            ->with('portal_access_login', $client->portal_login)
            ->with('portal_access_password', $plainPassword)
            ->with('portal_access_url', route('portal.login'))
            ->with('portal_access_whatsapp_message', $whatsAppMessage)
            ->with('portal_access_whatsapp_url', $this->buildWhatsAppUrl($client->phone, $whatsAppMessage));
    }

    /** Gera um link administrativo de redefinicao para compartilhar com o cliente */
    public function generateResetAccessLink(Client $client)
    {
        $this->assertCanManageClient($client);

        $this->ensurePortalLogin($client);

        if (! $client->portal_active) {
            $client->forceFill([
                'portal_active' => true,
                'portal_force_password_change' => true,
            ])->save();
        }

        $token = $this->issuePortalResetToken($client);
        $resetUrl = route('portal.password.reset', [
            'token' => $token,
            'login' => $client->portal_login,
        ]);

        $whatsAppMessage = implode("\n", [
            'Ola, ' . $client->name . '!',
            '',
            'Preparamos um link seguro e individual para voce definir sua senha do portal:',
            $resetUrl,
            '',
            'Login: ' . $client->portal_login,
            'Portal: ' . route('portal.login'),
            'Depois de definir a senha, complete apenas os dados do perfil que faltarem.',
        ]);

        $message = filled($client->email)
            ? 'Link de redefinicao gerado para <strong>' . e($client->email) . '</strong> e disponivel para copia.'
            : 'Link de redefinicao gerado para envio manual. O cliente pode definir a senha mesmo sem e-mail cadastrado.';

        return redirect()->route('clients.portal.access', $client)
            ->with('portal_access_sent', new HtmlString($message))
            ->with('portal_access_context', 'reset-link')
            ->with('portal_access_login', $client->portal_login)
            ->with('portal_access_url', route('portal.login'))
            ->with('portal_access_reset_url', $resetUrl)
            ->with('portal_access_whatsapp_message', $whatsAppMessage)
            ->with('portal_access_whatsapp_url', $this->buildWhatsAppUrl($client->phone, $whatsAppMessage));
    }

    /** Revoga o acesso do cliente ao portal */
    public function revokeAccess(Client $client)
    {
        $this->assertCanManageClient($client);

        $client->update(['portal_active' => false]);

        return back()->with('success', 'Acesso ao portal revogado.');
    }

    /** Lista orçamentos de um cliente (admin) */
    /** Admin confirma orçamento e cria uma Venda */
    public function adminConfirmQuote(Request $request, ClientQuoteRequest $quote)
    {
        $this->assertCanManageClient($quote->client);

        $validated = $request->validate([
            'total_price'    => ['required', 'numeric', 'min:0'],
            'payment_method' => ['required', 'string'],
            'tipo_pagamento' => ['required', 'in:a_vista,parcelado'],
            'parcelas'       => ['required_if:tipo_pagamento,parcelado', 'nullable', 'integer', 'min:1', 'max:120'],
        ]);

        $sale = Sale::create([
            'client_id'       => $quote->client_id,
            'user_id'         => Auth::id(),
            'total_price'     => $validated['total_price'],
            'amount_paid'     => 0,
            'status'          => 'pendente',
            'payment_method'  => $validated['payment_method'],
            'tipo_pagamento'  => $validated['tipo_pagamento'],
            'parcelas'        => $validated['tipo_pagamento'] === 'parcelado' ? ($validated['parcelas'] ?? 1) : 1,
            'source'          => 'portal',
            'portal_quote_id' => $quote->id,
        ]);

        foreach ($quote->items ?? [] as $item) {
            if (empty($item['product_id'])) {
                continue;
            }
            $product = Product::withoutGlobalScopes()->find($item['product_id']);
            if (!$product) {
                continue;
            }
            $promo = $product->livePromotion();
            SaleItem::create([
                'sale_id'    => $sale->id,
                'product_id' => $product->id,
                'quantity'   => (int) ($item['quantity'] ?? 1),
                // Com escolhas (estofado, ferragem), o preço do pedido já tem o valor a mais.
                'price_sale' => ! empty($item['choices']) ? (float) ($item['price_ref'] ?? 0) : ($promo ? (float) $promo->promo_price : ($product->price_sale ?? $item['price_ref'] ?? 0)),
                'original_price' => $promo ? $promo->original_price : null,
                'promotion_id'   => $promo?->id,
                'price'      => $product->price_sale ?? $item['price_ref'] ?? 0,
            ] + self::saleChoices($item));

        }

        $sale->applyStockIfDue();

        $quote->update([
            'status'       => 'approved',
            'quoted_total' => $validated['total_price'],
            'responded_at' => now(),
        ]);

        return $this->redirectWithClientNotice($quote, $sale, "Pedido confirmado! Venda #{$sale->id} criada com sucesso.");
    }

    /**
     * Depois de confirmar ou recusar: volta à lista de pedidos do cliente com
     * o botão "Avisar cliente no WhatsApp" pronto (e e-mail, se configurado).
     */
    private function redirectWithClientNotice(ClientQuoteRequest $quote, ?Sale $sale, string $message)
    {
        $orders = app(PortalOrderService::class);
        $client = $quote->client;
        $mailed = $orders->mailClient($quote, $client);

        // Quem confirmou/recusou pela tela Pedidos do portal volta para ela, já no pedido.
        $back = request()->input('voltar') === 'pedidos'
            ? redirect()->route('sales.portal-orders', ['pedido' => $quote->id])
            : redirect()->route('clients.portal.quotes', $quote->client_id);

        return $back
            ->with('success', $message)
            ->with('portal_notify', [
                'quote_id'  => $quote->id,
                'status'    => $quote->status,
                'sale_id'   => $sale?->id,
                'client'    => $client?->name,
                'has_phone' => $orders->hasWhatsappPhone($client),
                'mailed'    => $mailed,
                'url'       => route('clients.portal.quotes.whatsapp', $quote),
                'message'   => $orders->whatsappMessage($quote, $client, $this->storeName($quote), $sale),
            ]);
    }

    /** Abre o aviso no WhatsApp (wa.me) e registra que o cliente foi avisado. */
    public function adminWhatsappQuote(ClientQuoteRequest $quote)
    {
        $this->assertCanManageClient($quote->client);

        $quote->forceFill(['client_notified_at' => now()]);
        $quote->timestamps = false;
        $quote->save();

        $sale = $quote->status === 'approved' ? $quote->sale : null;

        return redirect()->away(app(PortalOrderService::class)->whatsappUrl($quote, $quote->client, $this->storeName($quote), $sale));
    }

    private function storeName(ClientQuoteRequest $quote): ?string
    {
        return User::whereKey($quote->user_id)->value('name') ?? Auth::user()?->name;
    }

    /** Admin visualiza orçamentos de um cliente */
    public function adminClientQuotes(Client $client)
    {
        $this->assertCanManageClient($client);

        $quotes = ClientQuoteRequest::where('client_id', $client->id)->with('sale')->latest()->get();

        return view('clients.portal-quotes', compact('client', 'quotes'));
    }

    /** Responde a um orçamento (admin) */
    public function adminRespondQuote(Request $request, ClientQuoteRequest $quote)
    {
        $this->assertCanManageClient($quote->client);

        $validated = $request->validate([
            'status'       => ['required', 'in:pending,reviewing,quoted,approved,rejected'],
            'admin_notes'  => ['nullable', 'string', 'max:2000'],
            'quoted_total' => ['nullable', 'numeric', 'min:0'],
            'valid_until'  => ['nullable', 'date', 'after:today'],
        ]);

        $changed = $quote->status !== $validated['status'];
        if ($changed && in_array($validated['status'], ClientQuoteRequest::CLIENT_UPDATE_STATUSES, true)) {
            $validated['responded_at'] = now();
        }

        $quote->update($validated);

        if ($changed && $quote->status === 'rejected') {
            return $this->redirectWithClientNotice($quote, null, "Pedido #{$quote->id} recusado.");
        }

        return back()->with('success', 'Orçamento atualizado!');
    }

    private function assertCanManageClient(Client $client): void
    {
        $user = Auth::user();

        abort_unless(
            $user instanceof \App\Models\User
            && ($user->isAdmin() || (int) $user->id === (int) $client->user_id),
            403
        );
    }

    private function buildPortalAccessPayload(string $plainPassword): array
    {
        return [
            'portal_password' => Hash::make($plainPassword),
            'portal_active' => true,
            'portal_force_password_change' => true,
            'portal_profile_completed_at' => null,
            'portal_token' => null,
            'portal_token_expires_at' => null,
        ];
    }

    private function buildPortalAccessMessage(Client $client, string $plainPassword): string
    {
        return implode("\n", [
            'Ola, ' . $client->name . '!',
            '',
            'Seu acesso ao portal foi liberado.',
            'Portal: ' . route('portal.login'),
            'Login: ' . $client->portal_login,
            'Senha temporaria: ' . $plainPassword,
            '',
            'No primeiro acesso, troque a senha e complete apenas os dados do seu cadastro.',
            'Se quiser, depois voce tambem pode conectar sua conta Google dentro do proprio portal.',
        ]);
    }

    private function ensurePortalLogin(Client $client): void
    {
        if (filled($client->portal_login) && ! $client->hasLegacyPortalLogin()) {
            return;
        }

        $client->forceFill([
            'portal_login' => Client::generateUniquePortalLogin($client->name, $client->id),
        ])->save();

        $client->refresh();
    }

    private function issuePortalResetToken(Client $client): string
    {
        $plainToken = Str::random(64);

        $client->forceFill([
            'portal_token' => Hash::make($plainToken),
            'portal_token_expires_at' => now()->addMinutes(60),
        ])->save();

        return $plainToken;
    }

    private function hasValidPortalResetToken(Client $client, string $plainToken): bool
    {
        if (blank($client->portal_token) || blank($client->portal_token_expires_at)) {
            return false;
        }

        if ($client->portal_token_expires_at->isPast()) {
            return false;
        }

        return Hash::check($plainToken, $client->portal_token);
    }

    private function buildAddressFromProfileData(array $data): ?string
    {
        $parts = array_filter([
            $data['street'] ?? null,
            $data['number'] ?? null,
            $data['complement'] ?? null,
            $data['neighborhood'] ?? null,
            $data['city'] ?? null,
            $data['state'] ?? null,
            $data['cep'] ?? null,
        ]);

        return $parts ? implode(', ', $parts) : null;
    }

    private function buildWhatsAppUrl(?string $phone, string $message): string
    {
        $digits = $this->normalizeDigits($phone);

        if ($digits !== null && $digits !== '') {
            if (strlen($digits) === 10 || strlen($digits) === 11) {
                $digits = '55' . $digits;
            }

            return 'https://api.whatsapp.com/send?phone=' . $digits . '&text=' . urlencode($message);
        }

        return 'https://api.whatsapp.com/send?text=' . urlencode($message);
    }

    private function normalizeDigits(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return preg_replace('/\D+/', '', (string) $value);
    }

    private function normalizePhone(?string $value): ?string
    {
        return $this->normalizeDigits($value);
    }

    private function normalizeCep(?string $value): ?string
    {
        return $this->normalizeDigits($value);
    }

    private function formatPhoneForStorage(?string $value): ?string
    {
        $digits = $this->normalizePhone($value);

        if (blank($digits)) {
            return null;
        }

        if (strlen($digits) === 10) {
            return preg_replace('/^(\d{2})(\d{4})(\d{4})$/', '($1) $2-$3', $digits);
        }

        if (strlen($digits) === 11) {
            return preg_replace('/^(\d{2})(\d{5})(\d{4})$/', '($1) $2-$3', $digits);
        }

        return $digits;
    }

    private function formatDocumentForStorage(?string $value): ?string
    {
        $digits = $this->normalizeDigits($value);

        if (blank($digits)) {
            return null;
        }

        if (strlen($digits) === 11) {
            return preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $digits);
        }

        if (strlen($digits) === 14) {
            return preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $digits);
        }

        return $digits;
    }

    private function formatCepForStorage(?string $value): ?string
    {
        $digits = $this->normalizeCep($value);

        if (blank($digits)) {
            return null;
        }

        if (strlen($digits) === 8) {
            return preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', $digits);
        }

        return $digits;
    }
}
