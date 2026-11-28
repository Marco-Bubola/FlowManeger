<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Preços do Marco (28/11/2026): tábua de pinus 30 × 300 cm = R$ 99; cedrinho ≈ R$ 140 (a confirmar).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('quote_materials')) {
            return;
        }
        $now = now();
        foreach (DB::table('quote_materials')->distinct()->pluck('user_id') as $uid) {
            // o pinus por metro que ainda está no valor de fábrica
            DB::table('quote_materials')->where('user_id', $uid)->where('name', 'Tábua de pinus 30 cm × 2,5 cm')->where('price', 22)
                ->update(['price' => 33, 'note' => 'tábua 30 × 300 cm = R$ 99', 'updated_at' => $now]);
            $pos = (int) DB::table('quote_materials')->where('user_id', $uid)->max('position');
            foreach ([['Tábua de pinus 30 × 300 cm', 99, 'R$ 33 o metro', false], ['Tábua de cedrinho 30 × 300 cm', 140, 'confirmar o preço; R$ 46,67 o metro', true]] as [$name, $price, $note, $est]) {
                if (DB::table('quote_materials')->where('user_id', $uid)->where('name', $name)->exists()) {
                    continue;
                }
                $row = ['user_id' => $uid, 'category' => 'Madeira', 'name' => $name, 'unit' => 'un', 'price' => $price, 'note' => $note,
                    'position' => ++$pos, 'created_at' => $now, 'updated_at' => $now];
                if (Schema::hasColumn('quote_materials', 'estimated')) {
                    $row['estimated'] = $est;
                }
                DB::table('quote_materials')->insert($row);
            }
        }
    }

    public function down(): void
    {
    }
};
