<?php

namespace App\Promotion;

/** Quantité totale obtenue pour k promotions d'une recette. */
final readonly class Distribution
{
    /**
     * @param list<array{from: int, to: int, count: int}> $histogram tirages (ou mesures pour k = 1)
     */
    public function __construct(
        public string $recipeId,
        public int $promotions,
        public string $source,
        public int $measures,
        public int $guaranteed,
        public int $p10,
        public int $median,
        public int $p90,
        public float $mean,
        public array $histogram,
    ) {
    }
}
