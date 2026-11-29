<?php

namespace App\Catalog;

/** Une promotion à la Forge mystique : quantités par promotion. */
final readonly class Recipe
{
    /**
     * @param string           $id          « <départ>-to-<produit> », stable (URL, base)
     * @param Item             $input       matériau de départ (250 ou 50 exemplaires)
     * @param int              $tierFrom    palier du départ, déduit du produit
     * @param int              $minimum     quantité garantie (« (xN) » du wiki)
     * @param list<Ingredient> $ingredients dans l'ordre du wiki
     */
    public function __construct(
        public string $id,
        public Item $output,
        public Item $input,
        public int $inputQuantity,
        public int $tierFrom,
        public string $category,
        public int $minimum,
        public array $ingredients,
    ) {
    }

    /**
     * Groupe de rendement (docs/spec.md § 3) : les recettes d'un même groupe
     * partagent leurs mesures. Ex. « 250x40 », « 50x7 ».
     */
    public function yieldGroup(): string
    {
        return $this->inputQuantity.'x'.$this->minimum;
    }

    /** @return array<int, int> quantité par id d'objet */
    public function quantities(): array
    {
        $quantities = [];
        foreach ($this->ingredients as $ingredient) {
            $quantities[$ingredient->item->id] = $ingredient->quantity;
        }

        return $quantities;
    }
}
