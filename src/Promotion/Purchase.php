<?php

namespace App\Promotion;

/** Un ingrédient à acheter (cost = prix payé) ou lié au compte (cost = valeur du profil). */
final readonly class Purchase
{
    public function __construct(
        public int $itemId,
        public int $quantity,
        public int $cost,
    ) {
    }
}
