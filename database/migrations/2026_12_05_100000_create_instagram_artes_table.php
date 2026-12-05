<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Artes para o Instagram (post 4:5 e story 9:16) que o robô cria no Canva, ligadas ao produto e à variação. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('instagram_artes')) {
            return;
        }
        Schema::create('instagram_artes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->unsignedBigInteger('product_id')->index();          // produto pai
            $t->unsignedBigInteger('variation_id')->nullable()->index(); // variação (cor/tamanho), quando a arte é dela
            $t->string('formato', 10);                               // post | story
            $t->string('papel', 20)->default('capa');               // capa | variacao | medidas | detalhe | novidade | preco
            $t->string('status', 12)->default('nova');              // nova | aprovada | descartada | postada
            $t->string('origem', 10)->default('robo');              // robo | app
            $t->string('arquivo', 255);                              // disco public
            $t->string('sha1', 40)->nullable();
            $t->string('lote', 40)->nullable();
            $t->string('estilo', 40)->nullable();                    // ambiente pedido ao Canva
            $t->timestamp('aprovada_em')->nullable();
            $t->timestamp('postada_em')->nullable();
            $t->softDeletes();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_artes');
    }
};
