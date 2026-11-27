<?php

namespace App\Profile;

use App\Market\PriceMode;

/** Réglages d'un profil (docs/spec.md § 5, Réglages). */
final readonly class ProfileSettings
{
    public function __construct(
        /** Valeur d'une pierre philosophale, en cuivres (0 : quasi gratuite). */
        public int $stoneValue,
        /** Valeur d'un cristal mystique, en cuivres. */
        public int $crystalValue,
        public PriceMode $priceMode,
    ) {
    }

    public static function defaults(): self
    {
        return new self(0, 0, PriceMode::Instant);
    }
}
