<?php

namespace App\Promotion;

use App\Market\PriceMode;

final readonly class Comparison
{
    /** @param list<Option> $options « vendre » d'abord */
    public function __construct(
        public int $itemId,
        public int $quantity,
        public PriceMode $mode,
        public array $options,
        public ?string $pricesFetchedAt,
    ) {
    }

    /** L'option disponible au meilleur gain médian (docs/spec.md § 4). */
    public function recommended(): Option
    {
        $best = $this->options[0];
        foreach ($this->options as $option) {
            if ($option->available && $option->value->median > $best->value->median) {
                $best = $option;
            }
        }

        return $best;
    }
}
