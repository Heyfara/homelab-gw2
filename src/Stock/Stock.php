<?php

namespace App\Stock;

/** Ce que possède un compte, limité aux objets du catalogue. */
final readonly class Stock
{
    /**
     * @param array<int, array<string, int>> $items   par id d'objet : quantité par source
     * @param list<string>                   $skipped sources non lues faute de droit
     */
    public function __construct(
        public array $items,
        public ?int $spiritShards,
        public array $skipped,
        public string $fetchedAt,
    ) {
    }

    public function quantity(int $itemId): int
    {
        return array_sum($this->items[$itemId] ?? []);
    }

    /** @return array<int, int> quantité totale par objet */
    public function holdings(): array
    {
        return array_map(array_sum(...), $this->items);
    }
}
