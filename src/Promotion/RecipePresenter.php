<?php

namespace App\Promotion;

use App\Catalog\ItemNames;
use App\Catalog\Recipe;

/** Tableaux JSON des recettes ; reflétés par assets/http/types.ts. */
final readonly class RecipePresenter
{
    public function __construct(private ItemNames $names)
    {
    }

    /** @return array<string, mixed> */
    public function recipe(Recipe $recipe, Distribution $oneOrMore): array
    {
        return [
            'id' => $recipe->id,
            'output' => $this->names->describe($recipe->output),
            'input' => $this->names->describe($recipe->input),
            'inputQuantity' => $recipe->inputQuantity,
            'family' => $recipe->output->family,
            'category' => $recipe->category,
            'tierFrom' => $recipe->tierFrom,
            'minimum' => $recipe->minimum,
            'yieldGroup' => $recipe->yieldGroup(),
            'ingredients' => array_map(
                fn ($g): array => ['item' => $this->names->describe($g->item), 'quantity' => $g->quantity],
                $recipe->ingredients,
            ),
            'yield' => self::summary($oneOrMore),
        ];
    }

    /** @return array<string, mixed> */
    public function distribution(Distribution $d): array
    {
        return ['promotions' => $d->promotions, ...self::summary($d), 'histogram' => $d->histogram];
    }

    /** @return array{source: string, measures: int, guaranteed: int, p10: int, median: int, p90: int, mean: float} */
    private static function summary(Distribution $d): array
    {
        return [
            'source' => $d->source,
            'measures' => $d->measures,
            'guaranteed' => $d->guaranteed,
            'p10' => $d->p10,
            'median' => $d->median,
            'p90' => $d->p90,
            'mean' => round($d->mean, 1),
        ];
    }
}
