<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Volt\Volt;

// Importe o componente Livewire corretamente
use App\Livewire\Banks\BanksIndex;
use App\Livewire\Banks\CreateBank; // <--- Verifique se o 'use' está correto
use App\Livewire\Banks\EditBank;

// Importar componentes Livewire de produtos
use App\Livewire\Products\ProductsIndex;
use App\Livewire\Products\CreateProduct;
use App\Livewire\Products\EditProduct;
use App\Livewire\Products\CreateKit;
use App\Livewire\Products\EditKit;
use App\Livewire\Products\UploadProducts;
use App\Livewire\Products\ShowProduct;
use App\Livewire\Products\BarcodeScanner;
use App\Livewire\Products\BulkEditProducts;
use App\Livewire\Promotions\PromotionsIndex;
use App\Livewire\Promotions\PromotionsCreate;

// Importar componentes Livewire de clientes
use App\Livewire\Clients\ClientsIndex;
use App\Livewire\Clients\CreateClient;
use App\Livewire\Clients\EditClient;
use App\Livewire\Clients\ClientResumo;
use App\Livewire\Clients\ClientFaturas;
use App\Livewire\Clients\ClientTransferencias;
use App\Livewire\Clients\ClientDashboard;

// Importar componentes Livewire de vendas
use App\Livewire\Sales\SalesIndex;
use App\Livewire\Sales\CreateSale;
use App\Livewire\Sales\ShowSale;
use App\Livewire\Sales\EditSale;
use App\Livewire\Sales\AddProducts;
use App\Livewire\Sales\EditPrices;
use App\Livewire\Sales\AddPayments;
use App\Livewire\Sales\EditPayments;

// Importar componentes Livewire de categorias
use App\Livewire\Categories\CategoriesIndex;
use App\Livewire\Categories\CreateCategory;
use App\Livewire\Categories\EditCategory;

// Importar componentes Livewire de cashbook
use App\Livewire\Cashbook\CashbookIndex;
use App\Livewire\Cashbook\CreateCashbook;
use App\Livewire\Cashbook\EditCashbook;
use App\Livewire\Cashbook\UploadCashbook;

// Importar componentes Livewire de invoices
use App\Livewire\Invoices\InvoicesIndex;
use App\Livewire\Invoices\CreateInvoice;
use App\Livewire\Invoices\EditInvoice;
use App\Livewire\Invoices\CopyInvoice;
use App\Livewire\Invoices\UploadInvoice;

// Importar componentes Livewire de dashboard
use App\Livewire\Dashboard\DashboardIndex;
use App\Livewire\Dashboard\DashboardCashbook;
use App\Livewire\Dashboard\DashboardProducts;
use App\Livewire\Dashboard\DashboardSales;

// Importar todos os controladores que você usa
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ChangePasswordController;
use App\Http\Controllers\ClientController;

use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\ClientPortalController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InfoUserController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\ResetController;
use App\Http\Controllers\SessionsController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\ProductController;
use App\Models\Client;
use App\Http\Controllers\UploadInvoiceController;
use App\Http\Controllers\CashbookController;
// Importar componentes Livewire de cofrinhos
use App\Livewire\Cofrinhos\CofrinhoIndex;
use App\Livewire\Cofrinhos\CreateCofrinho;
use App\Livewire\Cofrinhos\EditCofrinho;
use App\Livewire\Cofrinhos\ShowCofrinho;

// Importar componentes Livewire de consórcios
use App\Livewire\Consortiums\ConsortiumsIndex;
use App\Livewire\Consortiums\CreateConsortium;
use App\Livewire\Consortiums\EditConsortium;
use App\Livewire\Consortiums\ShowConsortium;
use App\Livewire\Consortiums\ConsortiumDraw;
use App\Livewire\Consortiums\AddContemplationProducts;
use App\Livewire\Consortiums\AddParticipants;

// Importar componentes Livewire de metas e objetivos
use App\Livewire\Goals\GoalsDashboard;
use App\Livewire\Goals\GoalsBoard;
use App\Livewire\Goals\CreateGoal;
use App\Livewire\Goals\EditGoal;

// Importar componentes Livewire de hábitos diários
use App\Livewire\DailyHabits\DailyHabitsDashboard;
use App\Livewire\DailyHabits\CreateHabit;
use App\Livewire\DailyHabits\EditHabit;

// Importar componentes Livewire de conquistas
use App\Livewire\Achievements\AchievementsPage;

use App\Http\Controllers\UploadCashbookController;
use App\Http\Controllers\ClienteResumoController;

// Navegadores e iPhone pedem estes caminhos fixos; os arquivos ficam no build do Vite.
Route::get('/favicon.ico', fn () => redirect(\Illuminate\Support\Facades\Vite::asset('resources/images/icons/favicon.ico'), 301));
Route::get('/apple-touch-icon.png', fn () => redirect(\Illuminate\Support\Facades\Vite::asset('resources/images/icons/apple-touch-icon-180.png'), 301));
Route::get('/apple-touch-icon-precomposed.png', fn () => redirect(\Illuminate\Support\Facades\Vite::asset('resources/images/icons/apple-touch-icon-180.png'), 301));
// Manifesto do app (instalar na tela de início): escopo "/" para o app inteiro abrir em tela
// cheia no iPhone/Android, não só a primeira tela. Vem por rota porque o deploy não envia public/*.
Route::get('/manifest.webmanifest', function () {
    $icon = fn (string $f) => \Illuminate\Support\Facades\Vite::asset('resources/images/icons/' . $f);

    return response()->json([
        'name' => 'FlowManager',
        'short_name' => 'FlowManager',
        'id' => '/dashboard',
        'start_url' => '/dashboard',
        'scope' => '/',
        'display' => 'standalone',
        'orientation' => 'any',
        'background_color' => '#0f172a',
        'theme_color' => '#0f172a',
        'lang' => 'pt-BR',
        'icons' => [
            ['src' => $icon('pwa-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => $icon('pwa-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => $icon('apple-touch-icon-180.png'), 'sizes' => '180x180', 'type' => 'image/png'],
        ],
    ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
})->name('manifest');

Route::get('/', function () {
    return view('welcome', ['lp' => \App\Support\LandingStyle::forRequest()]);
})->name('home');

Route::get('/dashboard', DashboardIndex::class)
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

// Mapa do site geral: aponta para o mapa de cada loja que quer aparecer no Google (robots.txt indica aqui).
Route::get('/sitemap.xml', [\App\Http\Controllers\PortalFeedController::class, 'index'])->middleware('throttle:30,1')->name('sitemap.index');

// Orçamento que o cliente abre pelo link (sem login): só preço, prazo e fotos, nunca o custo.
Route::get('/o/{token}', [\App\Http\Controllers\QuotePublicController::class, 'show'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:60,1')->name('orcamento.public');
Route::get('/o/{token}/pdf', [\App\Http\Controllers\QuotePublicController::class, 'pdf'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:20,1')->name('orcamento.public.pdf');
Route::post('/o/{token}/resposta', [\App\Http\Controllers\QuotePublicController::class, 'respond'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:10,1,orcamento-resposta')->name('orcamento.public.respond');

// Rotas públicas do portal — sem autenticação (deve vir antes dos grupos com middleware)
Route::prefix('portal')->name('portal.')->group(function () {
    // Ícone da loja (favicon e tela de início) e o manifesto do catálogo, feitos da logo da loja.
    Route::get('/icone/{userId}/{size}.png', function (int $userId, int $size) {
        $png = \App\Services\Portal\StoreIcon::png($userId, $size);
        if ($png === null) {
            return redirect(\Illuminate\Support\Facades\Vite::asset('resources/images/icons/' . ($size >= 180 ? 'apple-touch-icon-180.png' : 'favicon-32.png')));
        }

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=604800']);
    })->whereNumber(['userId', 'size'])->name('icon');
    Route::get('/app/{userId}.webmanifest', fn (int $userId) => response()->json(\App\Services\Portal\StoreIcon::manifest($userId), 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
        ->whereNumber('userId')->name('manifest');
    Route::get('/catalogo/{userId?}', [ClientPortalController::class, 'publicCatalog'])->name('catalog');
    // Foto do produto em JPG para a prévia do link no WhatsApp (que não mostra .webp).
    Route::get('/catalogo/{userId}/vistos', [ClientPortalController::class, 'recentlyViewed'])->whereNumber('userId')->middleware('throttle:60,1')->name('catalog.seen');
    // Pedir orçamento sob medida / reforma, com fotos (com ou sem login)
    Route::get('/catalogo/{userId}/pedir-orcamento', [\App\Http\Controllers\PortalCustomQuoteController::class, 'create'])->whereNumber('userId')->name('custom-quote.create');
    Route::post('/catalogo/{userId}/pedir-orcamento', [\App\Http\Controllers\PortalCustomQuoteController::class, 'store'])->whereNumber('userId')->middleware('throttle:6,1,orcamento-pedido')->name('custom-quote.store');
    Route::get('/catalogo/{userId}/frete', [ClientPortalController::class, 'shippingQuote'])->whereNumber('userId')->middleware('throttle:30,1')->name('catalog.shipping');
    Route::get('/catalogo/{userId}/pagina/{page}', [ClientPortalController::class, 'storePage'])->whereNumber('userId')->whereIn('page', ['sobre', 'trocas', 'entrega', 'privacidade', 'termos'])->name('store-page');
    Route::post('/catalogo/{userId}/carrinho', [\App\Http\Controllers\PortalCartController::class, 'save'])->whereNumber('userId')->middleware('throttle:60,1')->name('cart.save');
    Route::get('/catalogo/{userId}/carrinho/{token}', [\App\Http\Controllers\PortalCartController::class, 'restore'])->whereNumber('userId')->middleware('throttle:30,1')->name('cart.restore');
    Route::get('/catalogo/{userId}/monte-seu-kit', [ClientPortalController::class, 'kitBuilder'])->whereNumber('userId')->name('kit');
    Route::get('/catalogo/{userId}/produto/{product}/{slug?}', [ClientPortalController::class, 'productPage'])->whereNumber(['userId', 'product'])->name('product');
    // Google e Instagram: lista de produtos (Google Shopping / loja do Instagram) e mapa do site da loja.
    Route::get('/catalogo/{userId}/produtos.xml', [\App\Http\Controllers\PortalFeedController::class, 'feed'])->whereNumber('userId')->middleware('throttle:30,1')->name('feed');
    Route::get('/catalogo/{userId}/sitemap.xml', [\App\Http\Controllers\PortalFeedController::class, 'sitemap'])->whereNumber('userId')->middleware('throttle:30,1')->name('sitemap');
    Route::get('/catalogo/{userId}/foto/{product}.jpg', [ClientPortalController::class, 'previewImage'])->whereNumber(['userId', 'product'])->name('catalog.preview-image');
    // Entrada do portal sem login: redireciona autenticados ao dashboard, convidados ao catálogo (via cookie) ou login
    Route::get('/', [ClientPortalController::class, 'portalHome'])->name('home');
    // Meus favoritos (sem login: ids do aparelho pela URL) e "Avise-me". O JSON confere o login no controller.
    Route::get('/favoritos', [\App\Http\Controllers\PortalWishlistController::class, 'index'])->name('favorites');
    Route::post('/favoritos/alternar', [\App\Http\Controllers\PortalWishlistController::class, 'toggle'])->name('favorites.toggle');
    Route::post('/favoritos/sincronizar', [\App\Http\Controllers\PortalWishlistController::class, 'sync'])->name('favorites.sync');
    Route::patch('/favoritos/{product}/avisos', [\App\Http\Controllers\PortalWishlistController::class, 'notify'])->whereNumber('product')->name('favorites.notify');
});

Route::middleware('guest:portal')->prefix('portal')->name('portal.')->group(function () {
    Route::get('/login', [ClientPortalController::class, 'showLogin'])->name('login');
    Route::post('/login', [ClientPortalController::class, 'login'])->name('login.post');
    Route::get('/criar-conta', [ClientPortalController::class, 'showRegister'])->name('register');
    Route::post('/criar-conta', [ClientPortalController::class, 'register'])->name('register.post');
    Route::get('/auth/google', [ClientPortalController::class, 'redirectToGoogle'])->name('google.redirect');
    Route::get('/auth/google/callback', [ClientPortalController::class, 'handleGoogleCallback'])->name('google.callback');
    Route::get('/esqueci-a-senha', [ClientPortalController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/esqueci-a-senha', [ClientPortalController::class, 'sendResetLink'])->name('password.email');
    Route::get('/resetar-senha/{token}', [ClientPortalController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/resetar-senha', [ClientPortalController::class, 'resetPassword'])->name('password.update');
});

Route::middleware('portal.auth')->prefix('portal')->name('portal.')->group(function () {
    Route::get('/painel', [ClientPortalController::class, 'dashboard'])->name('dashboard');
    Route::get('/vendas', [ClientPortalController::class, 'sales'])->name('sales');
    Route::get('/produtos', [ClientPortalController::class, 'products'])->name('products');
    Route::get('/orcamentos', [ClientPortalController::class, 'quotes'])->name('quotes');
    Route::get('/orcamentos/novo', [ClientPortalController::class, 'createQuote'])->name('quotes.create');
    Route::post('/orcamentos', [ClientPortalController::class, 'storeQuote'])->name('quotes.store');
    Route::post('/catalogo/{userId}/produto/{product}/avaliar', [ClientPortalController::class, 'storeReview'])->whereNumber(['userId', 'product'])->middleware('throttle:10,1')->name('product.review');
    Route::post('/catalogo/{userId}/monte-seu-kit', [ClientPortalController::class, 'storeKit'])->whereNumber('userId')->middleware('throttle:10,1')->name('kit.store');
    Route::post('/cupom', [ClientPortalController::class, 'checkCoupon'])->middleware('throttle:20,1')->name('coupon.check');
    Route::get('/orcamentos/{quote}', [ClientPortalController::class, 'showQuote'])->name('quotes.show');
    // Pagamento online do pedido (Pix pelo Mercado Pago)
    Route::get('/orcamentos/{quote}/pagar', [\App\Http\Controllers\PortalPaymentController::class, 'show'])->name('quotes.pay');
    Route::get('/orcamentos/{quote}/pagamento', [\App\Http\Controllers\PortalPaymentController::class, 'status'])->name('quotes.pay.status');
    Route::post('/orcamentos/{quote}/combinar', [\App\Http\Controllers\PortalPaymentController::class, 'manual'])->name('quotes.manual');
    Route::post('/orcamentos/{quote}/boleto', [\App\Http\Controllers\PortalPaymentController::class, 'boleto'])->name('quotes.pay.boleto');
    Route::post('/orcamentos/{quote}/cartao', [\App\Http\Controllers\PortalPaymentController::class, 'card'])->middleware('throttle:10,1')->name('quotes.pay.card');
    Route::patch('/orcamentos/{quote}/resposta', [ClientPortalController::class, 'respondToQuote'])->name('quotes.respond');
    Route::get('/orcamentos/{quote}/editar', [ClientPortalController::class, 'editQuote'])->name('quotes.edit');
    Route::put('/orcamentos/{quote}', [ClientPortalController::class, 'updateQuote'])->name('quotes.update');
    Route::delete('/orcamentos/{quote}', [ClientPortalController::class, 'destroyQuote'])->name('quotes.destroy');
    Route::get('/perfil', [ClientPortalController::class, 'profile'])->name('profile');
    Route::patch('/perfil', [ClientPortalController::class, 'updateProfile'])->name('profile.update');
    Route::get('/perfil/meus-dados', [\App\Http\Controllers\PortalPrivacyController::class, 'data'])->middleware('throttle:10,1')->name('profile.data');
    Route::post('/perfil/encerrar', [\App\Http\Controllers\PortalPrivacyController::class, 'close'])->middleware('throttle:5,1')->name('profile.close');
    Route::post('/logout', [ClientPortalController::class, 'logout'])->name('logout');
});

// --- Rotas Autenticadas ---
Route::middleware(['auth'])->group(function () {

    // --- Rotas de Dashboards (Livewire) ---
    Route::get('/dashboard/main', DashboardIndex::class)->name('dashboard.index');
    Route::get('/dashboard/cashbook', DashboardCashbook::class)->name('dashboard.cashbook');
    Route::get('/dashboard/products', DashboardProducts::class)->name('dashboard.products');
    Route::get('/dashboard/sales', DashboardSales::class)->name('dashboard.sales');
    Route::get('/dashboard/banks', \App\Livewire\Dashboard\DashboardBanks::class)->name('dashboard.banks');
    // Dashboard de Clientes
    Route::get('/dashboard/clients', \App\Livewire\Dashboard\DashboardClientes::class)->name('dashboard.clients');

     // Suas rotas para Livewire
    Route::get('/banks', BanksIndex::class)->name('banks.index');
    Route::get('/banks/create', CreateBank::class)->name('banks.create'); // <--- A rota aponta para a classe
    Route::get('/banks/{bank}/edit', EditBank::class)->name('banks.edit');


    // --- Rotas de Invoices/Faturas (Livewire) ---
    Route::get('/invoices/{bankId?}', InvoicesIndex::class)->name('invoices.index');
    Route::get('/invoices/{bankId}/create', CreateInvoice::class)->name('invoices.create');
    Route::get('/invoices/{invoiceId}/edit', EditInvoice::class)->name('invoices.edit');
    Route::get('/invoices/{invoiceId}/copy', CopyInvoice::class)->name('invoices.copy');
    Route::get('/invoices/{bankId}/upload', UploadInvoice::class)->name('invoices.upload');
    Route::post('/invoices/{id}/toggle-dividida', [ClienteResumoController::class, 'toggleDividida'])->name('invoices.toggleDividida');

    // --- Rotas de Clientes (Livewire) ---
    Route::get('/clients', ClientsIndex::class)->name('clients.index');
    Route::get('/clients/create', CreateClient::class)->name('clients.create');
    Route::get('/clients/etiquetas', \App\Livewire\Clients\ClientTags::class)->name('clients.tags');
    Route::get('/clients/automacoes', \App\Livewire\Clients\ClientAutomations::class)->name('clients.automations');
    Route::get('/clients/{client}/edit', EditClient::class)->name('clients.edit');

    // --- Rotas de Resumo Financeiro do Cliente (Livewire) ---
    Route::get('/clients/{cliente}/dashboard', ClientDashboard::class)->name('clients.dashboard');
    Route::get('/clients/{cliente}/resumo', ClientResumo::class)->name('clients.resumo');
    Route::get('/clients/{cliente}/historico', \App\Livewire\Clients\ClientHistory::class)->name('clients.historico');
    Route::get('/tarefas', \App\Livewire\Tasks\TasksIndex::class)->name('tasks.index');
    Route::get('/clients/{cliente}/faturas', ClientFaturas::class)->name('clients.faturas');
    Route::get('/clients/{cliente}/transferencias/{tipo?}', ClientTransferencias::class)->name('clients.transferencias');
    Route::get('/clients/{client}/portal/access', [ClientPortalController::class, 'accessPage'])->name('clients.portal.access');
    Route::post('/clients/{client}/portal/send-access', [ClientPortalController::class, 'sendAccess'])->name('clients.portal.send-access');
    Route::post('/clients/{client}/portal/reset-access-link', [ClientPortalController::class, 'generateResetAccessLink'])->name('clients.portal.reset-access-link');
    Route::delete('/clients/{client}/portal/revoke-access', [ClientPortalController::class, 'revokeAccess'])->name('clients.portal.revoke-access');
    Route::get('/clients/{client}/portal/quotes', [ClientPortalController::class, 'adminClientQuotes'])->name('clients.portal.quotes');
    Route::patch('/clients/portal/quotes/{quote}', [ClientPortalController::class, 'adminRespondQuote'])->name('clients.portal.quotes.update');
    Route::post('/clients/portal/quotes/{quote}/confirm', [ClientPortalController::class, 'adminConfirmQuote'])->name('clients.portal.quotes.confirm');
    Route::get('/clients/portal/quotes/{quote}/whatsapp', [ClientPortalController::class, 'adminWhatsappQuote'])->name('clients.portal.quotes.whatsapp');
    Route::post('/clients/portal/quotes/{quote}/devolver', [\App\Http\Controllers\PortalPaymentController::class, 'refund'])->name('clients.portal.quotes.refund');

    // Manter algumas rotas específicas se necessário
    // Route::get('/client/{id}/data', [SaleController::class, 'getClientData']);
    // Route::get('/clients/{id}/history', [ClientController::class, 'getPurchaseHistory'])->name('clients.history');

    // --- Rotas de Produtos (Livewire) ---
    Route::get('/products', ProductsIndex::class)->name('products.index');
    Route::get('/products/create', CreateProduct::class)->name('products.create');
    Route::get('/products/{product}/edit', EditProduct::class)->name('products.edit');
    Route::get('/products/{product}/desmembrar', \App\Livewire\Products\BreakdownKit::class)->name('products.breakdown');
    Route::get('/products/show/{productCode}', ShowProduct::class)->name('products.show');
    Route::get('/products/kit/create', CreateKit::class)->name('products.kit.create');
    Route::get('/products/kit/moveis/create', \App\Livewire\Products\FurnitureKit::class)->name('products.kit.moveis.create');
    Route::get('/products/kit/moveis/{kit}/edit', \App\Livewire\Products\FurnitureKit::class)->name('products.kit.moveis.edit');
    Route::get('/products/kit/{kit}/edit', EditKit::class)->name('products.kit.edit');
    Route::get('/products/upload', UploadProducts::class)->name('products.upload');
    Route::get('/products/importar-planilha', \App\Livewire\Products\ImportSheet::class)->name('products.import-sheet');
    Route::get('/products/importar-ficha', \App\Livewire\Products\ImportFicha::class)->name('products.import-ficha');
    Route::get('/products/importar-ficha/questionario.md', fn () => response()->download(resource_path('views/docs/questionario-produto-stylo.md'), 'questionario-produto-stylo.md', ['Content-Type' => 'text/markdown; charset=UTF-8']))->name('products.import-ficha.questionario');
    Route::get('/products/importar-planilha/modelo.csv', fn () => \App\Livewire\Products\ImportSheet::templateResponse())->name('products.import-sheet.template');
    Route::get('/products/bulk-edit', BulkEditProducts::class)->name('products.bulk-edit');
    Route::get('/products/barcode-scanner', BarcodeScanner::class)->name('products.barcode-scanner');
    Route::get('/products/variation-stock', \App\Livewire\Products\VariationStockFix::class)->name('products.variation-stock');
    Route::get('/products/interessados', \App\Livewire\Products\InterestedClients::class)->name('products.interested');

    // --- Instagram: postar pelo app ---
    Route::get('/instagram', \App\Livewire\Instagram\PostsIndex::class)->name('instagram.index');
    Route::get('/instagram/novo', \App\Livewire\Instagram\PostComposer::class)->name('instagram.create');
    Route::get('/instagram/artes', \App\Livewire\Instagram\ArtesIndex::class)->name('instagram.artes');
    Route::get('/instagram/{post}/editar', \App\Livewire\Instagram\PostComposer::class)->whereNumber('post')->name('instagram.edit');
    Route::get('/instagram/conectar', [\App\Http\Controllers\InstagramAuthController::class, 'redirect'])->name('instagram.connect');
    Route::get('/instagram/retorno', [\App\Http\Controllers\InstagramAuthController::class, 'callback'])->name('instagram.callback');

    // --- Promoções ---
    Route::get('/promotions', PromotionsIndex::class)->name('promotions.index');
    Route::get('/promotions/create', PromotionsCreate::class)->name('promotions.create');
    Route::get('/promotions/report', \App\Livewire\Promotions\PromotionsReport::class)->name('promotions.report');
    Route::get('/promotions/kits', \App\Livewire\Promotions\PortalKits::class)->name('promotions.kits');
    Route::get('/promotions/cupons', \App\Livewire\Promotions\PortalCoupons::class)->name('promotions.coupons');
    Route::get('/promotions/vitrine', \App\Livewire\Promotions\PortalStorefront::class)->name('promotions.storefront');
    Route::get('/promotions/avaliacoes', \App\Livewire\Promotions\PortalReviews::class)->name('promotions.reviews');
    Route::get('/promotions/carrinhos', \App\Livewire\Promotions\PortalCarts::class)->name('promotions.carts');
    Route::get('/promotions/pix-e-pontos', \App\Livewire\Promotions\PortalRewards::class)->name('promotions.rewards');
    Route::get('/promotions/google-e-instagram', \App\Livewire\Promotions\PortalMarketing::class)->name('promotions.marketing');
    Route::get('/promotions/relatorio-do-site', \App\Livewire\Promotions\PortalReport::class)->name('promotions.site-report');
    Route::get('/promotions/paginas-de-produto', \App\Livewire\Promotions\ProductPages::class)->name('promotions.product-pages');
    Route::get('/promotions/paginas-de-produto/montar', \App\Livewire\Promotions\ProductLayoutEditor::class)->name('promotions.product-layout');
    Route::get('/promotions/paginas-de-produto/{product}', \App\Livewire\Promotions\ProductPageEditor::class)->whereNumber('product')->name('promotions.product-page.edit');
    Route::get('/promotions/vitrine/banner/novo', \App\Livewire\Promotions\BannerEditor::class)->name('promotions.storefront.banner.create');
    Route::get('/promotions/vitrine/banner/{banner}/editar', \App\Livewire\Promotions\BannerEditor::class)->whereNumber('banner')->name('promotions.storefront.banner.edit');
    Route::get('/promotions/vitrine/colecao/nova', \App\Livewire\Promotions\CollectionEditor::class)->name('promotions.storefront.collection.create');
    Route::get('/promotions/vitrine/colecao/{collection}/editar', \App\Livewire\Promotions\CollectionEditor::class)->whereNumber('collection')->name('promotions.storefront.collection.edit');

    // Manter rotas que ainda usam controller para funcionalidades específicas
    // Route::get('/products/search', [ProductController::class, 'search'])->name('products.search');
    // Route::post('/products/update-all', [ProductController::class, 'updateAll'])->name('products.updateAll');
    // Route::post('/update-stock/{productId}', [SaleController::class, 'updateStock']);

    // --- Rotas de Vendas (Livewire) ---
    // Orçamentos de produto sob medida e de reforma (o custo nunca vai ao cliente)
    Route::get('/orcamentos', \App\Livewire\Quotes\QuotesIndex::class)->name('orcamentos.index');
    Route::get('/orcamentos/novo', \App\Livewire\Quotes\QuoteEditor::class)->name('orcamentos.create');
    Route::get('/orcamentos/materiais', \App\Livewire\Quotes\QuoteMaterials::class)->name('orcamentos.materials');
    Route::get('/orcamentos/estofados-e-cores', \App\Livewire\Quotes\ChoiceCatalogs::class)->name('orcamentos.choices');
    Route::get('/orcamentos/ajustes', \App\Livewire\Quotes\QuoteSettings::class)->name('orcamentos.settings');
    Route::get('/orcamentos/{quote}', \App\Livewire\Quotes\ShowQuote::class)->whereNumber('quote')->name('orcamentos.show');
    Route::get('/orcamentos/{quote}/editar', \App\Livewire\Quotes\QuoteEditor::class)->whereNumber('quote')->name('orcamentos.edit');
    Route::get('/orcamentos/{quote}/pdf', [\App\Http\Controllers\QuotePublicController::class, 'ownerPdf'])->whereNumber('quote')->name('orcamentos.pdf');
    Route::get('/sales', SalesIndex::class)->name('sales.index');
    Route::get('/sales/create', CreateSale::class)->name('sales.create');
    Route::get('/sales/pedidos-do-portal', \App\Livewire\Sales\PortalOrders::class)->name('sales.portal-orders');
    Route::get('/sales/{id}', ShowSale::class)->name('sales.show');
    Route::get('/sales/{id}/edit', EditSale::class)->name('sales.edit');
    Route::get('/sales/{sale}/add-products', AddProducts::class)->name('sales.add-products');
    Route::get('/sales/{saleId}/edit-prices', EditPrices::class)->name('sales.edit-prices');
    Route::get('/sales/{saleId}/add-payments', AddPayments::class)->name('sales.add-payments');
    Route::get('/sales/{saleId}/edit-payments', EditPayments::class)->name('sales.edit-payments');

    // Export de relatórios (CSV/XLSX)
    Route::get('/reports/vendas/export', [\App\Http\Controllers\ReportExportController::class, 'exportVendas'])->name('reports.vendas.export');
    Route::get('/reports/dashboard-cashbook/export', [\App\Http\Controllers\ReportExportController::class, 'exportDashboardCashbook'])->name('reports.dashboard-cashbook.export');
    Route::get('/reports/dashboard-banks/export', [\App\Http\Controllers\ReportExportController::class, 'exportDashboardBanks'])->name('reports.dashboard-banks.export');
    Route::get('/reports/dashboard-products/export', [\App\Http\Controllers\ReportExportController::class, 'exportDashboardProducts'])->name('reports.dashboard-products.export');

    // Manter algumas rotas específicas do controller antigo se necessário
    // Route::get('/sales/{id}/export', [SaleController::class, 'export'])->name('sales.export');
    // Route::post('/update-stock/{productId}', [SaleController::class, 'updateStock']);
    // Route::post('/parcelas/{id}/pagar', [SaleController::class, 'pagarParcela'])->name('parcelas.pagar');

    // --- Rotas de Categorias (Livewire) ---
    Route::get('/categories', CategoriesIndex::class)->name('categories.index');
    Route::get('/categories/create', CreateCategory::class)->name('categories.create');
    Route::get('/categories/{category}/edit', EditCategory::class)->name('categories.edit');

    // --- Rotas de Livro Caixa (Livewire) ---
    Route::get('/cashbook', CashbookIndex::class)->name('cashbook.index');
    Route::get('/cashbook/create', CreateCashbook::class)->name('cashbook.create');
    Route::get('/cashbook/recorrentes', \App\Livewire\Cashbook\RecurringIndex::class)->name('cashbook.recurring');

    Route::get('/contas', \App\Livewire\Accounts\AccountsIndex::class)->name('accounts.index');

    // Lançar por print (tela, WhatsApp e bancos conectados)
    Route::get('/financas/lancar-por-print', \App\Livewire\Finance\PrintCapture::class)->name('finance.print-capture');
    Route::get('/financas/lancar-por-print/{capture}/imagem', [\App\Http\Controllers\FinanceCaptureController::class, 'image'])
        ->whereNumber('capture')->name('finance.print-capture.image');

    // Gestão: estoque, contas a receber e lucro
    Route::get('/gestao/estoque/movimentacoes', \App\Livewire\Gestao\StockMovements::class)->name('gestao.stock-movements');
    Route::get('/gestao/estoque/repor', \App\Livewire\Gestao\Restock::class)->name('gestao.restock');
    Route::get('/gestao/a-receber', \App\Livewire\Gestao\Receivables::class)->name('gestao.receivables');
    Route::get('/gestao/cobrancas', \App\Livewire\Gestao\Collections::class)->name('gestao.collections');
    Route::get('/gestao/lucro', \App\Livewire\Gestao\SalesProfit::class)->name('gestao.profit');
    Route::get('/gestao/lucro-real', \App\Livewire\Gestao\ChannelProfit::class)->name('gestao.channel-profit');
    Route::get('/cashbook/{cashbook}/edit', EditCashbook::class)->name('cashbook.edit');
    // Importar extrato é uma tela só (upload3); as duas versões antigas (uma de teste e outra
    // que dava erro) redirecionam para ela.
    Route::get('/cashbook/upload', fn () => redirect()->route('cashbook.upload2'))->name('cashbook.upload');
    Route::get('/cashbook/upload2', fn () => redirect()->route('cashbook.upload2'))->name('cashbook.upload.minimal');
    Route::get('/cashbook/upload3', \App\Livewire\Cashbook\UploadCashbook2::class)->name('cashbook.upload2');

    // --- Rotas de Cofrinhos (Livewire) ---
    Route::get('/cofrinhos', CofrinhoIndex::class)->name('cofrinhos.index');
    Route::get('/cofrinhos/create', CreateCofrinho::class)->name('cofrinhos.create');
    Route::get('/cofrinhos/{cofrinho}/edit', EditCofrinho::class)->name('cofrinhos.edit');
    Route::get('/cofrinhos/{cofrinho}', ShowCofrinho::class)->name('cofrinhos.show');

    // --- Rotas de Consórcios (Livewire) ---
    Route::get('/consortiums', ConsortiumsIndex::class)->name('consortiums.index');
    Route::get('/consortiums/create', CreateConsortium::class)->name('consortiums.create');
    Route::get('/consortiums/{consortium}/edit', EditConsortium::class)->name('consortiums.edit');
    Route::get('/consortiums/{consortium}', ShowConsortium::class)->name('consortiums.show');
    Route::get('/consortiums/{consortium}/draw', ConsortiumDraw::class)->name('consortiums.draw');
    Route::get('/consortiums/{consortium}/add-participants', AddParticipants::class)->name('consortiums.add-participants');
    Route::get('/consortiums/contemplation/{contemplation}/products', AddContemplationProducts::class)->name('consortiums.contemplation.products');
    Route::get('/clients/{client}/consortiums', \App\Livewire\Consortiums\ShowClientConsortiums::class)->name('clients.consortiums');

    // --- Centro de Conquistas: Metas + Hábitos unificados (Livewire) ---
    Route::get('/conquistas', \App\Livewire\Conquistas\ConquistasHub::class)->name('conquistas.hub');

    // --- Rotas de Metas e Objetivos (Livewire) ---
    Route::get('/goals', GoalsDashboard::class)->name('goals.dashboard');
    Route::get('/goals/board/{boardId}', GoalsBoard::class)->name('goals.board');
    Route::get('/goals/create/{boardId}', CreateGoal::class)->name('goals.create');
    Route::get('/goals/edit/{goalId}', EditGoal::class)->name('goals.edit');

    // --- Rotas de Hábitos Diários (Livewire) ---
    Route::get('/daily-habits', DailyHabitsDashboard::class)->name('daily-habits.dashboard');
    Route::get('/daily-habits/create', CreateHabit::class)->name('daily-habits.create');
    Route::get('/daily-habits/edit/{habitId}', EditHabit::class)->name('daily-habits.edit');
    // --- Rotas de Achievements/Conquistas (Livewire) ---
    Route::get('/achievements', AchievementsPage::class)->name('achievements.index');
    Route::get('/notificacoes', \App\Livewire\Notifications\NotificationsIndex::class)->name('notifications.index');

    // --- Preferências de usuário (persistência DB) ---
    Route::post('/settings/preferences/{group}', function(\Illuminate\Http\Request $req, string $group) {
        abort_unless(in_array($group, ['notifications', 'system', 'devices', 'appearance'], true), 422);
        $authUser = Auth::user();
        abort_unless($authUser instanceof \App\Models\User, 403);
        /** @var \App\Models\User $user */
        $user = $authUser;
        $prefs = is_array($user->preferences) ? $user->preferences : [];
        $prefs[$group] = $req->input('data', []);
        $user->update(['preferences' => $prefs]);
        return response()->json(['ok' => true]);
    })->name('settings.preferences.save');

    Route::prefix('settings/team')->name('settings.team.')->group(function () {
        Route::post('/', [TeamController::class, 'store'])->name('store');
        Route::patch('/', [TeamController::class, 'update'])->name('update');
        Route::post('/invite', [TeamController::class, 'invite'])->name('invite');
        Route::patch('/members/{member}', [TeamController::class, 'updateMember'])->name('members.update');
        Route::delete('/members/{member}', [TeamController::class, 'removeMember'])->name('members.destroy');
        Route::post('/invitations/{invitation}/accept', [TeamController::class, 'acceptInvitation'])->name('invitations.accept');
        Route::delete('/invitations/{invitation}', [TeamController::class, 'cancelInvitation'])->name('invitations.destroy');
        Route::delete('/leave', [TeamController::class, 'leave'])->name('leave');
        Route::post('/transfer', [TeamController::class, 'transferRecords'])->name('transfer');
    });

    // --- Rotas de Settings (Livewire Volt) ---
    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/team', 'settings.team')->name('settings.team');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
    Volt::route('settings/notifications', 'settings.notifications')->name('settings.notifications');
    Volt::route('settings/menu', 'settings.menu')->name('settings.menu');
    Volt::route('settings/security', 'settings.security')->name('settings.security');
    Volt::route('settings/system', 'settings.system')->name('settings.system');
    Volt::route('settings/devices', 'settings.devices')->name('settings.devices');
    Volt::route('settings/plan', 'settings.plan')->name('settings.plan');
    Volt::route('settings/connections', 'settings.connections')->name('settings.connections');
    Volt::route('settings/pagamentos', 'settings.payments')->name('settings.payments');
    Volt::route('settings/whatsapp', 'settings.whatsapp')->name('settings.whatsapp');
    Volt::route('settings/instagram', 'settings.instagram')->name('settings.instagram');
    Volt::route('settings/produtos', 'settings.products')->name('settings.products');
    Volt::route('settings/bancos-conectados', 'settings.bank-connections')->name('settings.bank-connections');

    // --- Outras Rotas ---
    Volt::route('settings', 'settings.index')->name('settings.index');
    // Route::get('user-management', [InfoUserController::class, 'index'])->name('user-management');
    // Route::get('/user-management/create', [InfoUserController::class, 'create'])->name('user.create');
    // Route::post('/user-management/create', [InfoUserController::class, 'store'])->name('user.store');
    // Route::delete('/user-management/{id}', [InfoUserController::class, 'destroy'])->name('user.delete');

});
// Rota de login fora do grupo de autenticação
Route::get('/login', function () {
    return view('session/login-session');
})->name('login');

// ==================== MERCADO LIVRE ROUTES ====================
use App\Http\Controllers\MercadoLivre\AuthController as MercadoLivreAuthController;
use App\Http\Controllers\MercadoLivre\WebhookController;
use App\Http\Controllers\MercadoLivre\ProductController as MercadoLivreProductController;
use App\Livewire\MercadoLivre\Settings;
use App\Livewire\MercadoLivre\ProductIntegration;
use App\Livewire\MercadoLivre\PublishProduct;
use App\Livewire\MercadoLivre\EditPublication;

Route::prefix('mercadolivre')->middleware(['auth'])->name('mercadolivre.')->group(function () {
    
    // Settings Page (Livewire Component)
    Route::get('/settings', function () {
        return view('layouts.settings-wrapper');
    })->name('settings');
    
    // Product Integration Page (Livewire Component)
    Route::get('/products', function () {
        Log::info('ROTA ACESSADA: /mercadolivre/products', [
            'user_id' => Auth::id(),
            'user_name' => Auth::user()?->name,
            'timestamp' => now()->toDateTimeString()
        ]);
        return view('layouts.product-integration-wrapper');
    })->name('products');
    
    // Publish Product Page - Nova publicação (sem produto pré-selecionado)
    Route::get('/products/publish/create', PublishProduct::class)
        ->name('products.publish.create');
    
    // Publish Product Page - Com produto pré-selecionado (do card)
    Route::get('/products/{product}/publish', PublishProduct::class)
        ->name('products.publish');
    
    // Publications Management
    Route::get('/publications', \App\Livewire\MercadoLivre\PublicationsList::class)
        ->name('publications');
    
    Route::get('/publications/{publication}', \App\Livewire\MercadoLivre\ShowPublication::class)
        ->name('publications.show');
    
    Route::get('/publications/{publication}/edit', EditPublication::class)
        ->name('publications.edit');
    
    // Orders Management
    Route::get('/orders', \App\Livewire\MercadoLivre\OrdersManager::class)
        ->name('orders');

    Route::get('/orders/{orderId}', \App\Livewire\MercadoLivre\ShowOrder::class)
        ->name('orders.show');

    // Questions (Perguntas de compradores)
    Route::get('/questions', \App\Livewire\MercadoLivre\Questions::class)
        ->name('questions');

    // Messages (Mensagens pós-venda)
    Route::get('/messages', \App\Livewire\MercadoLivre\Messages::class)
        ->name('messages');

    // Reputation (Reputação & Métricas)
    Route::get('/reputation', \App\Livewire\MercadoLivre\Reputation::class)
        ->name('reputation');

    // Mediations (Devoluções & Disputas)
    Route::get('/mediations', \App\Livewire\MercadoLivre\Mediations::class)
        ->name('mediations');

    // Promotions (Promoções)
    Route::get('/promotions', \App\Livewire\MercadoLivre\Promotions::class)
        ->name('promotions');

    // OAuth 2.0 Authentication
    Route::get('/auth/redirect', [MercadoLivreAuthController::class, 'redirect'])
        ->name('auth.redirect');
    
    Route::get('/auth/callback', [MercadoLivreAuthController::class, 'callback'])
        ->name('auth.callback')
        ->withoutMiddleware(['auth']); // Callback pode vir sem sessão ativa
    
    Route::post('/auth/disconnect', [MercadoLivreAuthController::class, 'disconnect'])
        ->name('auth.disconnect');
    
    // AJAX endpoints
    Route::get('/auth/status', [MercadoLivreAuthController::class, 'status'])
        ->name('auth.status');
    
    Route::post('/auth/test', [MercadoLivreAuthController::class, 'testConnection'])
        ->name('auth.test');
    
    // Product REST API endpoints
    Route::get('/api/products', [MercadoLivreProductController::class, 'index'])
        ->name('api.products.index');
    
    Route::post('/api/products/{id}/publish', [MercadoLivreProductController::class, 'publish'])
        ->name('api.products.publish');
    
    Route::post('/api/products/{id}/sync', [MercadoLivreProductController::class, 'sync'])
        ->name('api.products.sync');
    
    Route::post('/api/products/{id}/pause', [MercadoLivreProductController::class, 'pause'])
        ->name('api.products.pause');
    
    Route::post('/api/products/{id}/activate', [MercadoLivreProductController::class, 'activate'])
        ->name('api.products.activate');
    
    Route::delete('/api/products/{id}', [MercadoLivreProductController::class, 'delete'])
        ->name('api.products.delete');
    
    Route::post('/api/products/{id}/update-stock', [MercadoLivreProductController::class, 'updateStock'])
        ->name('api.products.update-stock');
    
    Route::post('/api/products/{id}/update-price', [MercadoLivreProductController::class, 'updatePrice'])
        ->name('api.products.update-price');
});

// Robô Móveis Stylo: as fichas ficam no banco do site (sem tela). /robo/conectar dá a chave ao robô já logado.
Route::middleware(['auth'])->get('/robo/conectar', [\App\Http\Controllers\Robo\FichasController::class, 'conectar'])->name('robo.conectar');
Route::prefix('robo-api')->name('robo-api.')->withoutMiddleware(['web'])->middleware(['robo.token', 'throttle:600,1'])
    ->controller(\App\Http\Controllers\Robo\FichasController::class)->group(function () {
        Route::get('/eu', 'eu')->name('eu');
        Route::get('/fichas', 'index')->name('fichas');
        Route::get('/fichas/ver', 'ver')->name('fichas.ver');
        Route::get('/fichas/arquivo', 'arquivo')->name('fichas.arquivo');
        Route::post('/fichas/salvar', 'salvar')->name('fichas.salvar');
        Route::post('/fichas/arquivo', 'enviarArquivo')->name('fichas.enviar-arquivo');
        Route::post('/fichas/excluir', 'excluir')->name('fichas.excluir');
        Route::get('/estoque', 'estoque')->name('estoque');
        Route::post('/estoque/somar', 'somarEstoque')->name('estoque.somar');
        Route::get('/materiais', 'materiais')->name('materiais');
        Route::post('/materiais', 'salvarMateriais')->name('materiais.salvar');
        Route::get('/escolhas', 'escolhas')->name('escolhas');
        Route::post('/escolhas/item', 'salvarEscolha')->name('escolhas.salvar');
        Route::post('/escolhas/excluir', 'excluirEscolha')->name('escolhas.excluir');
    });
Route::prefix('robo-api')->name('robo-api.')->withoutMiddleware(['web'])->middleware(['robo.token', 'throttle:600,1'])
    ->controller(\App\Http\Controllers\Robo\ArtesController::class)->group(function () {
        Route::get('/artes', 'index')->name('artes');
        Route::post('/artes', 'store')->name('artes.salvar');
    });

// Aviso do Mercado Pago sobre pagamentos do portal (público; o pagamento é conferido na API)
Route::post('/pagamentos/mercadopago/{user}/aviso', [\App\Http\Controllers\PortalPaymentController::class, 'webhook'])
    ->whereNumber('user')
    ->name('payments.mercadopago.webhook')
    ->withoutMiddleware(['auth', 'web']);

// WhatsApp Cloud API (Meta): verificação (GET) e mensagens (POST) do número de cada usuário
Route::get('/whatsapp/{user}/webhook', [\App\Http\Controllers\WhatsAppWebhookController::class, 'verify'])
    ->whereNumber('user')->name('whatsapp.webhook')->withoutMiddleware(['auth']);
Route::post('/whatsapp/{user}/webhook', [\App\Http\Controllers\WhatsAppWebhookController::class, 'receive'])
    ->whereNumber('user')->name('whatsapp.webhook.receive')
    ->withoutMiddleware(['auth', 'web', \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);

// Webhook endpoint (sem middleware auth - ML precisa acessar externamente)
Route::post('/mercadolivre/webhooks', [WebhookController::class, 'handle'])
    ->name('mercadolivre.webhooks.handle')
    ->withoutMiddleware(['auth', 'web']);

Route::get('/mercadolivre/webhooks/test', [WebhookController::class, 'test'])
    ->middleware('auth')
    ->name('mercadolivre.webhooks.test');
// ==================== END MERCADO LIVRE ROUTES ====================

// ==================== SHOPEE ROUTES ====================
use App\Http\Controllers\Shopee\AuthController as ShopeeAuthController;
use App\Http\Controllers\Shopee\WebhookController as ShopeeWebhookController;
use App\Livewire\Shopee\Settings as ShopeeSettings;
use App\Livewire\Shopee\PublishProduct as ShopeePublishProduct;
use App\Livewire\Shopee\PublicationsList as ShopeePublicationsList;
use App\Livewire\Shopee\OrdersList as ShopeeOrdersList;

Route::prefix('shopee')->middleware(['auth'])->name('shopee.')->group(function () {
    // Configurações da integração Shopee
    Route::get('/settings', ShopeeSettings::class)->name('settings');

    // Publicações
    Route::get('/publications', ShopeePublicationsList::class)->name('publications');

    // Pedidos (lista, detalhe e importação como venda)
    Route::get('/orders', ShopeeOrdersList::class)->name('orders');

    // Publicar produto
    Route::get('/products/publish/create', ShopeePublishProduct::class)
        ->name('products.publish.create');
    Route::get('/products/{product}/publish', ShopeePublishProduct::class)
        ->name('products.publish');

    // OAuth 2.0
    Route::get('/auth/connect', [ShopeeAuthController::class, 'connect'])->name('auth.connect');
    Route::get('/auth/callback', [ShopeeAuthController::class, 'callback'])
        ->name('auth.callback')
        ->withoutMiddleware(['auth']);
    Route::post('/auth/disconnect', [ShopeeAuthController::class, 'disconnect'])->name('auth.disconnect');
});

// Shopee Webhook — público, sem middleware (Shopee chama externamente)
Route::post('/shopee/webhook', [ShopeeWebhookController::class, 'handle'])
    ->name('shopee.webhook.handle')
    ->withoutMiddleware(['auth', 'web']);

Route::get('/shopee/webhook', [ShopeeWebhookController::class, 'verify'])
    ->name('shopee.webhook.verify')
    ->withoutMiddleware(['auth', 'web']);
// ==================== END SHOPEE ROUTES ====================


// ==================== SUBSCRIPTION ROUTES ====================
use App\Http\Controllers\SubscriptionController;

Route::middleware(['auth'])->prefix('subscription')->name('subscription.')->group(function () {
    Route::get('/plans',    [SubscriptionController::class, 'plans'])->name('plans');
    Route::get('/checkout/{plan}', [SubscriptionController::class, 'checkout'])->name('checkout');
    Route::post('/checkout',       [SubscriptionController::class, 'processCheckout'])->name('checkout.process');
    Route::get('/success',         [SubscriptionController::class, 'success'])->name('success');
    Route::post('/cancel',         [SubscriptionController::class, 'cancel'])->name('cancel');
});

// ==================== ADMIN ROUTES ====================
use App\Http\Controllers\Admin\PlansController as AdminPlansController;

Route::middleware(['auth'])->get('/access-center', [AdminPlansController::class, 'users'])->name('access.center');

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', fn () => redirect()->route('admin.plans.index'))->name('dashboard');

    // Plans CRUD
    Route::resource('plans', AdminPlansController::class)->except('show');
    Route::patch('plans/{plan}/toggle', [AdminPlansController::class, 'toggleActive'])->name('plans.toggle');
    Route::get('plans-users', [AdminPlansController::class, 'users'])->name('plans.users');
    Route::post('plans/grant', [AdminPlansController::class, 'grantAccess'])->name('plans.grant');
    Route::post('users/toggle-admin', [AdminPlansController::class, 'toggleAdmin'])->name('users.toggle-admin');
    Route::post('plans/gate', [AdminPlansController::class, 'toggleGate'])->name('plans.gate');
    Route::post('landing-style', [AdminPlansController::class, 'landingStyle'])->name('landing.style');

    // Subscriptions management
    Route::get('subscriptions', [AdminPlansController::class, 'subscriptions'])->name('subscriptions.index');
    Route::post('subscriptions/{subscription}/revoke', [AdminPlansController::class, 'revokeAccess'])->name('subscriptions.revoke');
    Route::post('subscriptions/{subscription}/extend', [AdminPlansController::class, 'extendSubscription'])->name('subscriptions.extend');
});

// ==================== PAYMENT WEBHOOKS (public, no auth) ====================
Route::post('/webhooks/stripe',      [SubscriptionController::class, 'webhookStripe'])
    ->name('webhooks.stripe')->withoutMiddleware(['auth', 'web']);
Route::post('/webhooks/mercadopago', [SubscriptionController::class, 'webhookMercadoPago'])
    ->name('webhooks.mercadopago')->withoutMiddleware(['auth', 'web']);
Route::post('/webhooks/pagseguro',   [SubscriptionController::class, 'webhookPagSeguro'])
    ->name('webhooks.pagseguro')->withoutMiddleware(['auth', 'web']);
// ==================== END SUBSCRIPTION/ADMIN ROUTES ====================

require __DIR__.'/auth.php';




