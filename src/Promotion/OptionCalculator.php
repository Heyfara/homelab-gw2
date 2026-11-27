<?php

namespace App\Promotion;

use App\Catalog\Catalog;
use App\Catalog\Recipe;
use App\Market\Market;
use App\Market\PriceMode;
use App\Profile\ProfileSettings;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Compare, pour N exemplaires d'un matériau : vendre, promouvoir k fois,
 * enchaîner deux promotions (docs/spec.md § 4, Options comparées).
 */
final readonly class OptionCalculator
{
    /** Tirages pour « enchaîner », réduits sur les très gros lots pour rester sous la seconde. */
    private const int CHAIN_DRAWS = 5000;
    private const int CHAIN_BUDGET = 2_000_000;

    public function __construct(
        private Catalog $catalog,
        private YieldRepository $yields,
        private Market $market,
        private Simulator $simulator,
    ) {
    }

    /**
     * @param array<int, int>|null $holdings   stock connu (par défaut : les N exemplaires seuls)
     * @param int|null             $promotions k imposé (par défaut : ce que N permet)
     */
    public function compare(int $itemId, int $quantity, ProfileSettings $settings, ?array $holdings = null, ?int $promotions = null, ?PriceMode $mode = null): Comparison
    {
        $mode ??= $settings->priceMode;
        $holdings = [$itemId => $quantity] + ($holdings ?? []);
        $holdings[$itemId] = $quantity;

        $firsts = $this->catalog->recipesFrom($itemId);
        $chains = [];
        foreach ($firsts as $first) {
            $chains[$first->id] = $this->catalog->recipesFrom($first->output->id);
        }

        $ids = [$itemId];
        foreach ([...$firsts, ...array_merge(...array_values($chains) ?: [[]])] as $recipe) {
            foreach ($recipe->ingredients as $ingredient) {
                if (!$ingredient->item->bound) {
                    $ids[] = $ingredient->item->id;
                }
            }
        }
        $books = $this->market->books(array_values(array_unique($ids)));
        $valuation = new Valuation($this->catalog, $books, $mode, $settings);

        [$sellTotal, $sellUnfilled] = $valuation->sell($itemId, $quantity);
        $options = [new Option('sell', [], 0, true, null, Range::exact($sellTotal), Range::exact(0), null, [], [], $sellUnfilled, false, $quantity)];

        foreach ($firsts as $first) {
            $k = $promotions ?? intdiv($quantity, $first->inputQuantity);
            if ($k < 1) {
                $reason = \sprintf('Il faut au moins %d exemplaires pour une promotion.', $first->inputQuantity);
                $options[] = Option::unavailable('promote', [$first->id], $reason);
                foreach ($chains[$first->id] as $second) {
                    $options[] = Option::unavailable('chain', [$first->id, $second->id], $reason);
                }
                continue;
            }

            $left = $holdings;
            $stage1 = $this->stage($valuation, $first, $k, $left, mainFromHoldings: true);
            [$leftoverSale] = $valuation->sell($itemId, $left[$itemId]);
            $left[$itemId] = 0;
            $fixed = $stage1['cost'] - $leftoverSale;

            $samples = $this->yields->samples($first->id);
            $totals = $this->simulator->simulate($samples, $k);
            $valueAt = static fn (int $outputs): int => $valuation->sell($first->output->id, $outputs)[0] - $fixed;
            $value = new Range($valueAt($totals->p10), $valueAt($totals->median), $valueAt($totals->p90));
            $options[] = new Option(
                'promote', [$first->id], $k, true, null, $value, $value->minus($sellTotal), null,
                $stage1['purchases'], $stage1['bound'],
                $stage1['unfilled'] + $valuation->sell($first->output->id, $totals->median)[1],
                $value->p10 < $sellTotal,
                $k * $first->inputQuantity,
                new Range($totals->p10, $totals->median, $totals->p90),
                $stage1['owned'],
            );

            foreach ($chains[$first->id] as $second) {
                $options[] = $this->chain($valuation, $first, $second, $k, $samples, $left, $fixed, $sellTotal, $stage1);
            }
        }

        $fetchedAt = null;
        foreach ($books as $book) {
            $fetchedAt = null === $fetchedAt || $book->fetchedAt < $fetchedAt ? $book->fetchedAt : $fetchedAt;
        }

        return new Comparison($itemId, $quantity, $mode, $options, $fetchedAt);
    }

    /**
     * Ingrédients de k promotions. Le matériau de départ vient du stock
     * ($mainFromHoldings) ou des produits de l'étape précédente (non compté).
     *
     * @param array<int, int> $holdings modifié
     *
     * @return array{cost: int, purchases: list<Purchase>, bound: list<Purchase>, owned: list<Purchase>, unfilled: int}
     */
    private function stage(Valuation $valuation, Recipe $recipe, int $k, array &$holdings, bool $mainFromHoldings): array
    {
        $cost = 0;
        $purchases = [];
        $bound = [];
        $owned = [];
        $unfilled = 0;
        foreach ($recipe->ingredients as $ingredient) {
            $needed = $ingredient->quantity * $k;
            if ($ingredient->item === $recipe->input) {
                if (!$mainFromHoldings) {
                    continue;
                }
                // Le matériau possédé est celui qu'on évalue : seul le manque coûte.
                $main = min($holdings[$recipe->input->id] ?? 0, $needed);
                $holdings[$recipe->input->id] = ($holdings[$recipe->input->id] ?? 0) - $main;
                $needed -= $main;
                if (0 === $needed) {
                    continue;
                }
                $none = [];
                $used = $valuation->consume($recipe->input->id, $needed, $none);
            } else {
                $used = $valuation->consume($ingredient->item->id, $needed, $holdings);
            }
            $cost += $used['cost'];
            $unfilled += $used['unfilled'];
            if (null !== $used['purchase']) {
                $purchases[] = $used['purchase'];
            }
            if (null !== $used['bound']) {
                $bound[] = $used['bound'];
            }
            if (null !== $used['owned']) {
                $owned[] = $used['owned'];
            }
        }

        return ['cost' => $cost, 'purchases' => $purchases, 'bound' => $bound, 'owned' => $owned, 'unfilled' => $unfilled];
    }

    /**
     * Enchaîner : le produit de la 1re étape alimente la 2de. Le nombre de 2es
     * promotions dépend du tirage : les deux étapes sont simulées ensemble.
     *
     * @param array<int, int>                                                                 $holdings stock après la 1re étape
     * @param array{cost: int, purchases: list<Purchase>, bound: list<Purchase>, owned: list<Purchase>, unfilled: int} $stage1
     */
    private function chain(Valuation $valuation, Recipe $first, Recipe $second, int $k, YieldSamples $samples1, array $holdings, int $fixed, int $sellTotal, array $stage1): Option
    {
        $values1 = $samples1->values;
        $values2 = $this->yields->samples($second->id)->values;
        $last1 = \count($values1) - 1;
        $last2 = \count($values2) - 1;
        $random = new Randomizer(new Mt19937(crc32('chain|'.$first->id.'|'.$second->id.'|'.$k)));
        $expected2 = max(1, (int) ($k * $samples1->mean / $second->inputQuantity));
        $draws = max(500, min(self::CHAIN_DRAWS, intdiv(self::CHAIN_BUDGET, $k + $expected2)));

        $stages = [];
        $results = [];
        $counts = [];
        $outputs = [];
        for ($draw = 0; $draw < $draws; ++$draw) {
            $t1 = 0;
            for ($i = 0; $i < $k; ++$i) {
                $t1 += $values1[$random->getInt(0, $last1)];
            }
            $k2 = intdiv($t1, $second->inputQuantity);
            if (!isset($stages[$k2])) {
                $left = $holdings;
                $stages[$k2] = $this->stage($valuation, $second, $k2, $left, mainFromHoldings: false);
            }
            $t2 = 0;
            for ($i = 0; $i < $k2; ++$i) {
                $t2 += $values2[$random->getInt(0, $last2)];
            }
            $results[] = $valuation->sell($second->output->id, $t2)[0]
                + $valuation->sell($first->output->id, $t1 - $k2 * $second->inputQuantity)[0]
                - $fixed - $stages[$k2]['cost'];
            $counts[] = $k2;
            $outputs[] = $t2;
        }
        sort($results);
        sort($counts);
        sort($outputs);

        $value = Range::of($results);
        $second2 = Range::of($counts);
        $median = $stages[$second2->median];

        return new Option(
            'chain', [$first->id, $second->id], $k, true, null, $value, $value->minus($sellTotal), $second2,
            self::merge([...$stage1['purchases'], ...$median['purchases']]), self::merge([...$stage1['bound'], ...$median['bound']]),
            $stage1['unfilled'] + $median['unfilled'],
            $value->p10 < $sellTotal,
            $k * $first->inputQuantity,
            Range::of($outputs),
            self::merge([...$stage1['owned'], ...$median['owned']]),
        );
    }

    /**
     * @param list<Purchase> $purchases
     *
     * @return list<Purchase>
     */
    private static function merge(array $purchases): array
    {
        $merged = [];
        foreach ($purchases as $p) {
            $merged[$p->itemId] = isset($merged[$p->itemId])
                ? new Purchase($p->itemId, $merged[$p->itemId]->quantity + $p->quantity, $merged[$p->itemId]->cost + $p->cost)
                : $p;
        }

        return array_values($merged);
    }
}
