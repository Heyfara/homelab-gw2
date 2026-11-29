<?php

namespace App\Promotion;

/**
 * Rendements mesurés retenus pour une recette (docs/spec.md § 4) : ceux de la
 * recette si elle en a assez, sinon ceux de son groupe ; à défaut, le minimum
 * garanti seul.
 */
final readonly class YieldSamples
{
    /**
     * @param string    $source  recipe | group | none
     * @param list<int> $values  rendements d'une promotion, triés
     * @param float     $mean    rendement moyen par promotion (saisies groupées comprises)
     * @param int       $minimum minimum garanti par promotion
     */
    public function __construct(
        public string $recipeId,
        public string $group,
        public string $source,
        public array $values,
        public float $mean,
        public int $minimum,
    ) {
    }

    public static function none(string $recipeId, string $group, int $minimum): self
    {
        return new self($recipeId, $group, 'none', [$minimum], $minimum, $minimum);
    }

    public function measures(): int
    {
        return 'none' === $this->source ? 0 : \count($this->values);
    }
}
