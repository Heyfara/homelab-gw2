<?php

namespace App\Catalog;

use App\Gw2\Gw2Api;
use App\Storage\Database;

/**
 * Recopie le catalogue (data/recipes.yaml) en base, avec les noms français et
 * les icônes de l'API. Relançable : met à jour sans dupliquer. Une recette
 * retirée du fichier reste en base (des observations peuvent la citer).
 */
final readonly class CatalogImporter
{
    public function __construct(
        private Database $db,
        private Gw2Api $api,
    ) {
    }

    /** @return array{items: int, recipes: int} */
    public function import(Catalog $catalog, string $sourceRef): array
    {
        $french = $this->api->items(array_map(static fn (Item $i): int => $i->id, $catalog->items()), 'fr');

        return $this->db->transaction(static function (\PDO $pdo) use ($catalog, $sourceRef, $french): array {
            $item = $pdo->prepare(<<<'SQL'
                INSERT INTO items (id, name_en, name_fr, icon, family, category, tier, bound)
                VALUES (:id, :name_en, :name_fr, :icon, :family, :category, :tier, :bound)
                ON CONFLICT (id) DO UPDATE SET name_en = excluded.name_en,
                    name_fr = COALESCE(excluded.name_fr, items.name_fr), icon = COALESCE(excluded.icon, items.icon),
                    family = excluded.family, category = excluded.category, tier = excluded.tier, bound = excluded.bound
                SQL);
            foreach ($catalog->items() as $i) {
                $item->execute([
                    'id' => $i->id, 'name_en' => $i->name,
                    'name_fr' => $french[$i->id]['name'] ?? null, 'icon' => $french[$i->id]['icon'] ?? null,
                    'family' => $i->family, 'category' => $i->category, 'tier' => $i->tier, 'bound' => (int) $i->bound,
                ]);
            }

            $recipe = $pdo->prepare(<<<'SQL'
                INSERT INTO recipes (id, output_item_id, input_item_id, input_quantity, minimum, category, tier_from, yield_group, source_ref)
                VALUES (:id, :output, :input, :input_quantity, :minimum, :category, :tier_from, :yield_group, :source_ref)
                ON CONFLICT (id) DO UPDATE SET output_item_id = excluded.output_item_id, input_item_id = excluded.input_item_id,
                    input_quantity = excluded.input_quantity, minimum = excluded.minimum, category = excluded.category,
                    tier_from = excluded.tier_from, yield_group = excluded.yield_group, source_ref = excluded.source_ref
                SQL);
            $clear = $pdo->prepare('DELETE FROM recipe_ingredients WHERE recipe_id = ?');
            $ingredient = $pdo->prepare('INSERT INTO recipe_ingredients (recipe_id, item_id, quantity, position) VALUES (?, ?, ?, ?)');
            foreach ($catalog->recipes() as $r) {
                $recipe->execute([
                    'id' => $r->id, 'output' => $r->output->id, 'input' => $r->input->id, 'input_quantity' => $r->inputQuantity,
                    'minimum' => $r->minimum, 'category' => $r->category, 'tier_from' => $r->tierFrom,
                    'yield_group' => $r->yieldGroup(), 'source_ref' => $sourceRef,
                ]);
                $clear->execute([$r->id]);
                foreach ($r->ingredients as $position => $g) {
                    $ingredient->execute([$r->id, $g->item->id, $g->quantity, $position]);
                }
            }

            return ['items' => \count($catalog->items()), 'recipes' => \count($catalog->recipes())];
        });
    }
}
