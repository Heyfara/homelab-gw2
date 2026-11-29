<?php

namespace App\Catalog;

final readonly class Ingredient
{
    public function __construct(
        public Item $item,
        public int $quantity,
    ) {
    }
}
