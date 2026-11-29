<?php

namespace App\Catalog;

/** Objets et recettes de data/recipes.yaml. */
final readonly class Catalog
{
    /**
     * @param array<int, Item>      $items   par id
     * @param array<string, Recipe> $recipes par id, dans l'ordre du fichier
     */
    public function __construct(
        private array $items,
        private array $recipes,
    ) {
    }

    /** @return list<Item> */
    public function items(): array
    {
        return array_values($this->items);
    }

    public function item(int $id): Item
    {
        return $this->items[$id] ?? throw new \OutOfBoundsException(\sprintf('Objet %d absent du catalogue.', $id));
    }

    public function hasItem(int $id): bool
    {
        return isset($this->items[$id]);
    }

    /** @return list<Recipe> */
    public function recipes(): array
    {
        return array_values($this->recipes);
    }

    public function recipe(string $id): Recipe
    {
        return $this->recipes[$id] ?? throw new \OutOfBoundsException(\sprintf('Recette « %s » absente du catalogue.', $id));
    }

    /** @return list<Recipe> recettes dont l'objet est le matériau de départ */
    public function recipesFrom(int $itemId): array
    {
        return array_values(array_filter($this->recipes, static fn (Recipe $r): bool => $r->input->id === $itemId));
    }
}
