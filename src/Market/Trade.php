<?php

namespace App\Market;

/** Résultat d'une vente (total net de taxes) ou d'un achat (total payé), en cuivres. */
final readonly class Trade
{
    public function __construct(
        public int $quantity,
        public int $total,
        /** Exemplaires que le carnet ne permet pas d'échanger. */
        public int $unfilled,
    ) {
    }
}
