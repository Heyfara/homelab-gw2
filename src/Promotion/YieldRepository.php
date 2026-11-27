<?php

namespace App\Promotion;

use App\Catalog\Catalog;
use App\Catalog\Recipe;
use App\Storage\Database;

/**
 * Choisit les mesures d'une recette (docs/spec.md § 4) : les siennes à partir
 * de 30 mesures d'une promotion, sinon celles de son groupe de rendement, à
 * défaut le minimum garanti. Les saisies de plusieurs promotions ne comptent
 * que pour la moyenne.
 */
final readonly class YieldRepository
{
    public const int OWN_MEASURES = 30;

    public function __construct(
        private Database $db,
        private Catalog $catalog,
    ) {
    }

    public function samples(string $recipeId): YieldSamples
    {
        return $this->all()[$recipeId] ?? throw new \OutOfBoundsException(\sprintf('Recette « %s » absente du catalogue.', $recipeId));
    }

    /** @return array<string, YieldSamples> par recette, dans l'ordre du catalogue */
    public function all(): array
    {
        $single = [];
        $totals = [];
        $rows = $this->db->pdo()->query('SELECT recipe_id, promotions, quantity_total FROM observations');
        foreach ($rows as $row) {
            if (1 === $row['promotions']) {
                $single[$row['recipe_id']][] = $row['quantity_total'];
            }
            $totals[$row['recipe_id']][0] = ($totals[$row['recipe_id']][0] ?? 0) + $row['quantity_total'];
            $totals[$row['recipe_id']][1] = ($totals[$row['recipe_id']][1] ?? 0) + $row['promotions'];
        }

        $groups = [];
        foreach ($this->catalog->recipes() as $recipe) {
            $groups[$recipe->yieldGroup()][] = $recipe->id;
        }

        $all = [];
        foreach ($this->catalog->recipes() as $recipe) {
            $ids = \count($single[$recipe->id] ?? []) >= self::OWN_MEASURES ? [$recipe->id] : $groups[$recipe->yieldGroup()];
            $all[$recipe->id] = $this->build($recipe, $ids, $single, $totals);
        }

        return $all;
    }

    /**
     * @param list<string>                      $ids
     * @param array<string, list<int>>          $single
     * @param array<string, array{0: int, 1: int}> $totals
     */
    private function build(Recipe $recipe, array $ids, array $single, array $totals): YieldSamples
    {
        $values = array_merge(...array_map(static fn (string $id): array => $single[$id] ?? [], $ids));
        if ([] === $values) {
            return YieldSamples::none($recipe->id, $recipe->yieldGroup(), $recipe->minimum);
        }
        sort($values);

        $sum = array_sum(array_map(static fn (string $id): int => $totals[$id][0] ?? 0, $ids));
        $count = array_sum(array_map(static fn (string $id): int => $totals[$id][1] ?? 0, $ids));

        return new YieldSamples(
            $recipe->id,
            $recipe->yieldGroup(),
            1 === \count($ids) ? 'recipe' : 'group',
            $values,
            $sum / $count,
            $recipe->minimum,
        );
    }
}
