<?php

namespace App\Silveress;

/** Une réponse au sondage : une promotion et la quantité obtenue. */
final readonly class Measurement
{
    public function __construct(
        public string $recipeId,
        public int $quantity,
        public string $observedAt,
        public string $sourceRef,
    ) {
    }
}
