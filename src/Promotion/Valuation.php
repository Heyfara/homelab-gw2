<?php

namespace App\Promotion;

use App\Catalog\Catalog;
use App\Market\OrderBook;
use App\Market\PriceMode;
use App\Profile\ProfileSettings;

/**
 * Valorise ventes et ingrédients pour un calcul d'options : vente nette
 * (carnet), coût des ingrédients (possédés au prix de vente, manquants au prix
 * d'achat, liés au compte à la valeur du profil).
 */
final class Valuation
{
    private const int STONE = 20796;
    private const int CRYSTAL = 20799;

    /** @var array<string, array{0: int, 1: int}> mémo des ventes */
    private array $sales = [];

    /** @param array<int, OrderBook> $books */
    public function __construct(
        private readonly Catalog $catalog,
        private readonly array $books,
        private readonly PriceMode $mode,
        private readonly ProfileSettings $settings,
    ) {
    }

    /** @return array{0: int, 1: int} [total net, exemplaires invendables] */
    public function sell(int $itemId, int $quantity): array
    {
        if ($quantity <= 0) {
            return [0, 0];
        }
        $key = $itemId.':'.$quantity;
        if (!isset($this->sales[$key])) {
            $trade = isset($this->books[$itemId]) ? $this->books[$itemId]->sell($quantity, $this->mode) : null;
            $this->sales[$key] = null === $trade ? [0, $quantity] : [$trade->total, $trade->unfilled];
        }

        return $this->sales[$key];
    }

    /**
     * Consomme $quantity exemplaires d'un ingrédient en puisant d'abord dans
     * $holdings (modifié).
     *
     * @param array<int, int> $holdings
     *
     * @return array{cost: int, purchase: ?Purchase, bound: ?Purchase, owned: ?Purchase, unfilled: int} owned : pris dans le stock, à sa valeur de vente
     */
    public function consume(int $itemId, int $quantity, array &$holdings): array
    {
        if ($this->catalog->item($itemId)->bound) {
            $unit = self::CRYSTAL === $itemId ? $this->settings->crystalValue : (self::STONE === $itemId ? $this->settings->stoneValue : 0);

            return ['cost' => $unit * $quantity, 'purchase' => null, 'bound' => new Purchase($itemId, $quantity, $unit * $quantity), 'owned' => null, 'unfilled' => 0];
        }

        $owned = min($holdings[$itemId] ?? 0, $quantity);
        $holdings[$itemId] = ($holdings[$itemId] ?? 0) - $owned;
        [$opportunity] = $this->sell($itemId, $owned);

        $missing = $quantity - $owned;
        $purchase = null;
        $unfilled = 0;
        if ($missing > 0) {
            $trade = isset($this->books[$itemId]) ? $this->books[$itemId]->buy($missing, $this->mode) : null;
            $paid = $trade?->total ?? 0;
            $unfilled = $trade?->unfilled ?? $missing;
            $purchase = new Purchase($itemId, $missing, $paid);
        }

        return [
            'cost' => $opportunity + ($purchase?->cost ?? 0),
            'purchase' => $purchase,
            'bound' => null,
            'owned' => $owned > 0 ? new Purchase($itemId, $owned, $opportunity) : null,
            'unfilled' => $unfilled,
        ];
    }
}
