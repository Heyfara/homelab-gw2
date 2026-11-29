<?php

namespace App\Promotion;

/**
 * Une option pour un matériau (docs/spec.md § 4) : vendre, promouvoir k fois,
 * ou enchaîner deux promotions. Valeur = ce que rapporte l'option, en
 * cuivres : ventes nettes − achats − valeur des autres ingrédients possédés
 * consommés − pierres et cristaux. Gain = valeur − « vendre ».
 */
final readonly class Option
{
    /**
     * @param string         $kind      sell | promote | chain
     * @param list<string>   $recipes
     * @param list<Purchase> $purchases ingrédients manquants (enchaîner : au nombre médian de 2es promotions)
     * @param list<Purchase> $bound     pierres philosophales, cristaux mystiques
     * @param list<Purchase> $fromStock autres ingrédients pris dans le stock (coût = valeur de vente)
     */
    public function __construct(
        public string $kind,
        public array $recipes,
        public int $promotions,
        public bool $available,
        public ?string $unavailableReason,
        public Range $value,
        public Range $gain,
        public ?Range $secondPromotions,
        public array $purchases,
        public array $bound,
        /** Exemplaires que le carnet ne permet pas de vendre ou d'acheter (médiane). */
        public int $unfilled,
        /** Son p10 est sous « vendre » : on peut y perdre. */
        public bool $riskierThanSelling,
        /** Exemplaires du matériau de départ utilisés (vendus, ou promus k × départ). */
        public int $inputUsed = 0,
        /** Exemplaires du produit final obtenus (enchaîner : ceux de la 2de étape). */
        public ?Range $outputQuantity = null,
        public array $fromStock = [],
    ) {
    }

    public static function unavailable(string $kind, array $recipes, string $reason): self
    {
        $zero = Range::exact(0);

        return new self($kind, $recipes, 0, false, $reason, $zero, $zero, null, [], [], 0, false);
    }
}
