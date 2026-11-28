<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Lista Madeira criada com "mm": a largura é em cm (Pinus 20 cm, Cedrinho 30 cm).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('choice_items') || ! Schema::hasTable('choice_catalogs')) {
            return;
        }
        $cats = DB::table('choice_catalogs')->where('kind', 'outro')->where('name', 'like', '%adeira%')->pluck('id');
        foreach (['Pinus 20', 'Pinus 25', 'Pinus 30', 'Cedrinho 30'] as $n) {
            DB::table('choice_items')->whereIn('choice_catalog_id', $cats)->where('name', $n . ' mm')->update(['name' => $n . ' cm']);
        }
    }

    public function down(): void
    {
    }
};
