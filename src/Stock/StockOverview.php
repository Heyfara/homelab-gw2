<?php

namespace App\Stock;

use App\Catalog\Catalog;
use App\Catalog\ItemNames;
use App\Catalog\Item;
use App\Market\Market;
use App\Market\OrderBook;
use App\Profile\ProfileSettingsRepository;
use App\Promotion\OptionCalculator;

/**
 * « Mon stock » (docs/spec.md § 5, écran 1) : les matériaux promouvables
 * possédés, chacun avec sa meilleure option, triés par gain médian.
 */
final readonly class StockOverview
{
    public function __construct(
        private ProfileStock $stocks,
        private Catalog $catalog,
        private Market $market,
        private OptionCalculator $calculator,
        private ProfileSettingsRepository $settings,
        private ItemNames $names,
    ) {
    }

    /** @return array<string, mixed> */
    public function build(string $profile, bool $refresh = false): array
    {
        $stock = $this->stocks->get($profile, $refresh);
        if (null === $stock) {
            return ['hasKey' => false, 'fetchedAt' => null, 'pricesFetchedAt' => null, 'skipped' => [], 'spiritShards' => null, 'materials' => [], 'bound' => []];
        }

        // Tous les carnets en un appel, avant les calculs (Market : cache et relecture).
        $books = $this->market->books(array_values(array_map(
            static fn (Item $i): int => $i->id,
            array_filter($this->catalog->items(), static fn (Item $i): bool => !$i->bound),
        )));

        $settings = $this->settings->get($profile);
        $holdings = $stock->holdings();
        $materials = [];
        $bound = [];
        foreach ($holdings as $itemId => $quantity) {
            $item = $this->catalog->item($itemId);
            if ($item->bound) {
                $bound[] = ['item' => $this->names->describe($item), 'quantity' => $quantity];
                continue;
            }
            if ($quantity < 1 || [] === $this->catalog->recipesFrom($itemId)) {
                continue;
            }
            $comparison = $this->calculator->compare($itemId, $quantity, $settings, $holdings);
            $best = $comparison->recommended();
            $materials[] = [
                'item' => $this->names->describe($item),
                'quantity' => $quantity,
                'sources' => $stock->items[$itemId],
                'sellValue' => $comparison->options[0]->value->median,
                'best' => [
                    'kind' => $best->kind,
                    'recipes' => $best->recipes,
                    'outputs' => array_map(fn (string $id): array => $this->names->describe($this->catalog->recipe($id)->output), $best->recipes),
                    'promotions' => $best->promotions,
                    'secondPromotions' => null === $best->secondPromotions ? null : ['p10' => $best->secondPromotions->p10, 'median' => $best->secondPromotions->median, 'p90' => $best->secondPromotions->p90],
                    'inputUsed' => $best->inputUsed,
                    'outputQuantity' => $best->outputQuantity?->median,
                    'value' => $best->value->median,
                    'gain' => $best->gain->median,
                    'riskierThanSelling' => $best->riskierThanSelling,
                ],
            ];
        }
        usort($materials, static fn (array $a, array $b): int => [$b['best']['gain'], $b['sellValue']] <=> [$a['best']['gain'], $a['sellValue']]);

        return [
            'hasKey' => true,
            'fetchedAt' => $stock->fetchedAt,
            // Relevé du plus ancien carnet : les prix les moins frais affichés.
            'pricesFetchedAt' => [] === $books ? null : min(array_map(static fn (OrderBook $b): ?string => $b->fetchedAt, $books)),
            'skipped' => $stock->skipped,
            'spiritShards' => $stock->spiritShards,
            'materials' => $materials,
            'bound' => $bound,
        ];
    }
}
