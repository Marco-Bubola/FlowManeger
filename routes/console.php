<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sincronização automática das publicações do Mercado Livre
// Executa a cada hora para manter os dados atualizados
Schedule::command('ml:sync-publications --limit=100')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground()
    ->onSuccess(function () {
        \Log::info('Sincronização automática de publicações ML executada com sucesso');
    })
    ->onFailure(function () {
        \Log::error('Falha na sincronização automática de publicações ML');
    });

// Renovação preventiva dos tokens OAuth do Mercado Livre (a cada hora)
Schedule::command('ml:refresh-tokens')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground();

// Notificações de consórcios (sorteios disponíveis, resgates pendentes e parcelas atrasadas)
Schedule::command('consortium:check-notifications')
    ->dailyAt('08:00')
    ->withoutOverlapping()
    ->runInBackground();

// Limpeza semanal de notificações antigas de consórcios
Schedule::command('consortium:check-notifications --clean')
    ->weeklyOn(1, '03:00')
    ->withoutOverlapping();

// Promoções: liga as agendadas e encerra as vencidas ou sem estoque
Schedule::command('promotions:refresh')
    ->hourly()
    ->withoutOverlapping();

// Pix do portal: confere os em aberto caso o aviso do Mercado Pago se perca
Schedule::command('payments:sync')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Lançamentos recorrentes do livro-caixa (aluguel, salário, assinaturas...)
Schedule::command('recorrentes:gerar')
    ->dailyAt('06:00')
    ->withoutOverlapping();

// Bancos conectados (Open Finance): traz as transações novas para o livro caixa e as faturas
Schedule::command('bancos:sincronizar')
    ->cron('15 */3 * * *')
    ->withoutOverlapping();

// Carrinho abandonado do catálogo: lembrança no WhatsApp (liga em Vitrine › Carrinhos abandonados)
Schedule::command('portal:carrinhos')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Estoque baixo: notifica produtos no mínimo/esgotados com sugestão de reposição
// Automações do CRM (aniversário, pós-venda, cliente sumido): tarefas com a mensagem pronta
Schedule::command('crm:automacoes')
    ->dailyAt('08:05')
    ->withoutOverlapping();

// Orçamentos sob medida e reforma: lembretes e vencimento
Schedule::command('orcamentos:automacoes')
    ->hourlyAt(10)
    ->withoutOverlapping();

// Tarefas e follow-ups dos clientes: aviso no sino no dia/hora marcada
Schedule::command('tasks:avisar')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

Schedule::command('stock:check-low')
    ->dailyAt('08:30')
    ->withoutOverlapping();

// Cobranças: resumo diário de parcelas vencendo hoje e vencidas sem lembrete
Schedule::command('reminders:due')
    ->dailyAt('09:00')
    ->withoutOverlapping();

// Shopee: renova os tokens que vencem em até 1 hora (a loja não desconecta
// mesmo sem uso; o refresh_token também é estendido a cada renovação)
Schedule::call(function () {
    $auth = app(\App\Services\Shopee\AuthService::class);
    \App\Models\ShopeeToken::where('is_active', true)
        ->where('expires_at', '<=', now()->addHour())
        ->get()
        ->each(function ($token) use ($auth) {
            try {
                $auth->refreshToken($token);
            } catch (\Throwable $e) {
                \Log::warning('Renovação agendada do token Shopee falhou', ['token_id' => $token->id, 'error' => $e->getMessage()]);
            }
        });
})->name('shopee:refresh-tokens')->everyThirtyMinutes()->withoutOverlapping();

// Instagram: publica os posts agendados (a cada minuto) e renova o acesso das contas (uma vez por dia)
Schedule::command('instagram:publicar')
    ->everyMinute()
    ->withoutOverlapping();
Schedule::command('instagram:publicar --resultados')
    ->cron('20 */3 * * *')
    ->withoutOverlapping();
Schedule::command('instagram:publicar --renovar')
    ->dailyAt('04:10')
    ->withoutOverlapping();
