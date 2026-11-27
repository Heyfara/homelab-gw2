<?php

namespace App\Catalog;

final readonly class Item
{
    /**
     * @param ?string $family   null pour un ingrédient lié au compte
     * @param ?string $category common | refined | fine ; null si lié au compte
     * @param ?int    $tier     palier GW2 (1 à 6) ; null si lié au compte
     * @param bool    $bound    lié au compte, absent du comptoir (pierre philosophale, cristal mystique)
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $family,
        public ?string $category,
        public ?int $tier,
        public bool $bound,
    ) {
    }
}
