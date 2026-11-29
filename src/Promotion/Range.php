<?php

namespace App\Promotion;

/** p10, médiane, p90 d'une grandeur simulée (cuivres ou quantités). */
final readonly class Range
{
    public function __construct(
        public int $p10,
        public int $median,
        public int $p90,
    ) {
    }

    public static function exact(int $value): self
    {
        return new self($value, $value, $value);
    }

    /** @param list<int> $values triées (rang le plus proche) */
    public static function of(array $values): self
    {
        $at = static fn (float $p): int => $values[max(0, (int) ceil($p * \count($values)) - 1)];

        return new self($at(0.1), $at(0.5), $at(0.9));
    }

    public function minus(int $value): self
    {
        return new self($this->p10 - $value, $this->median - $value, $this->p90 - $value);
    }
}
