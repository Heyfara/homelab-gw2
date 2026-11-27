<?php

namespace App\Market;

/**
 * Carnet d'un objet au comptoir (/v2/commerce/listings), prix unitaires bruts
 * en cuivres.
 */
final readonly class OrderBook
{
    /**
     * @param list<array{0: int, 1: int}> $buys  [prix, quantité], du plus cher au moins cher
     * @param list<array{0: int, 1: int}> $sells [prix, quantité], du moins cher au plus cher
     */
    public function __construct(
        public int $itemId,
        public array $buys,
        public array $sells,
        /** Date du relevé (ISO 8601). */
        public ?string $fetchedAt = null,
    ) {
    }

    public function bestBuy(): ?int
    {
        return $this->buys[0][0] ?? null;
    }

    public function bestSell(): ?int
    {
        return $this->sells[0][0] ?? null;
    }

    /** Vendre $quantity exemplaires : total net de taxes. */
    public function sell(int $quantity, PriceMode $mode): Trade
    {
        if (PriceMode::Patient === $mode) {
            $ask = $this->bestSell();
            $price = null !== $ask ? max(1, $ask - 1) : $this->bestBuy();

            return null === $price || 0 === $quantity
                ? new Trade(0, 0, $quantity)
                : new Trade($quantity, $quantity * Fees::net($price), 0);
        }

        return self::walk($this->buys, $quantity, Fees::net(...));
    }

    /** Acheter $quantity exemplaires : total payé (l'achat n'est pas taxé). */
    public function buy(int $quantity, PriceMode $mode): Trade
    {
        $bid = $this->bestBuy();
        if (PriceMode::Patient === $mode && null !== $bid) {
            return new Trade($quantity, $quantity * ($bid + 1), 0);
        }

        return self::walk($this->sells, $quantity, static fn (int $price): int => $price);
    }

    /**
     * @param list<array{0: int, 1: int}> $levels
     * @param callable(int): int          $unitValue
     */
    private static function walk(array $levels, int $quantity, callable $unitValue): Trade
    {
        $left = $quantity;
        $total = 0;
        foreach ($levels as [$price, $available]) {
            if ($left <= 0) {
                break;
            }
            $take = min($left, $available);
            $total += $take * $unitValue($price);
            $left -= $take;
        }

        return new Trade($quantity - $left, $total, $left);
    }
}
