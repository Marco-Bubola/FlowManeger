<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Conta do robô Stylo (05/12/2026):
 * - lista "Espuma": 2 cm (padrão) e 3 cm (+ R$ 12);
 * - listas da medida do estofado sob medida: Diâmetro, Largura e Comprimento, de 25 a 40 cm;
 * - cadeiras e banquetas estofadas passam a oferecer a espuma no portal.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('choice_items') || ! Schema::hasTable('robo_tokens') || ! Schema::hasColumn('products', 'choice_lists')) {
            return;
        }
        $cm = array_map(fn ($n) => [$n . ' cm', null, 0], range(25, 40));
        $lists = [
            'Espuma' => [['2 cm (padrão)', '#f1e6c8', 0], ['3 cm', '#e6cf8f', 12]],
            'Diâmetro do estofado' => $cm,
            'Largura do estofado' => $cm,
            'Comprimento do estofado' => $cm,
        ];
        $now = now();
        foreach (DB::table('robo_tokens')->distinct()->pluck('user_id') as $uid) {
            if (! DB::table('users')->where('id', $uid)->exists()) {
                continue;
            }
            $ids = [];
            foreach ($lists as $name => $items) {
                $cat = DB::table('choice_catalogs')->where('user_id', $uid)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
                $catId = $cat->id ?? DB::table('choice_catalogs')->insertGetId([
                    'user_id' => $uid, 'name' => $name, 'kind' => 'outro',
                    'position' => (int) DB::table('choice_catalogs')->where('user_id', $uid)->max('position') + 1,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $ids[$name] = $catId;
                $pos = (int) DB::table('choice_items')->where('choice_catalog_id', $catId)->max('position');
                foreach ($items as [$item, $hex, $extra]) {
                    if (! DB::table('choice_items')->where('choice_catalog_id', $catId)->whereRaw('LOWER(name) = ?', [mb_strtolower($item)])->exists()) {
                        DB::table('choice_items')->insert([
                            'user_id' => $uid, 'choice_catalog_id' => $catId, 'name' => $item, 'hex' => $hex,
                            'extra_price' => $extra, 'active' => true, 'position' => ++$pos, 'created_at' => $now, 'updated_at' => $now,
                        ]);
                    }
                }
            }

            // cadeiras e banquetas estofadas: o cliente escolhe a espuma
            $products = DB::table('products')->where('user_id', $uid)
                ->where(fn ($q) => $q->where('name', 'like', '%adeira%')->orWhere('name', 'like', '%anqueta%'))
                ->where(fn ($q) => $q->where('tipo', '!=', 'kit')->orWhereNull('tipo'))
                ->get(['id', 'parent_id', 'name', 'description', 'variation_value', 'choice_lists']);
            $orig = DB::table('products')->where('user_id', $uid)->whereNotNull('choice_lists')->pluck('choice_lists', 'id');
            foreach ($products as $p) {
                $t = mb_strtolower($p->name . ' ' . $p->variation_value . ' ' . $p->description);
                if (! preg_match('/corin|coran|courin|camur|estofad|suede|tecido|assento acolchoado/u', $t)) {
                    continue;
                }
                $cl = json_decode((string) $p->choice_lists, true) ?: [];
                // variação sem listas próprias usa as do principal: copia antes de pôr a espuma
                if (! $cl && $p->parent_id && isset($orig[$p->parent_id])) {
                    $cl = json_decode((string) $orig[$p->parent_id], true) ?: [];
                }
                if (collect($cl)->contains(fn ($l) => (int) ($l['c'] ?? 0) === $ids['Espuma'])) {
                    continue;
                }
                $cl[] = ['c' => $ids['Espuma'], 'l' => 'Espuma do assento', 'i' => null];
                DB::table('products')->where('id', $p->id)->update(['choice_lists' => json_encode($cl, JSON_UNESCAPED_UNICODE)]);
            }
        }
    }

    public function down(): void
    {
    }
};
