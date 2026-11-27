<?php

namespace App\Promotion;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Pour k promotions, tire 5 000 fois k rendements parmi les mesures et en
 * déduit la distribution du total (docs/spec.md § 4). Le tirage dépend de la
 * recette et de k : le même écran affiche toujours les mêmes chiffres.
 */
final class Simulator
{
    public const int DRAWS = 5000;
    public const int BINS = 24;

    public function simulate(YieldSamples $samples, int $promotions): Distribution
    {
        if ($promotions < 1) {
            throw new \InvalidArgumentException('Il faut au moins une promotion.');
        }

        if (1 === $promotions) {
            $totals = $samples->values;
        } else {
            $random = new Randomizer(new Mt19937(crc32($samples->recipeId.'|'.$promotions)));
            $last = \count($samples->values) - 1;
            $totals = [];
            for ($draw = 0; $draw < self::DRAWS; ++$draw) {
                $total = 0;
                for ($i = 0; $i < $promotions; ++$i) {
                    $total += $samples->values[$random->getInt(0, $last)];
                }
                $totals[] = $total;
            }
            sort($totals);
        }

        return new Distribution(
            $samples->recipeId,
            $promotions,
            $samples->source,
            $samples->measures(),
            $samples->minimum * $promotions,
            self::percentile($totals, 0.1),
            self::percentile($totals, 0.5),
            self::percentile($totals, 0.9),
            $samples->mean,
            self::histogram($totals),
        );
    }

    /** @param list<int> $sorted rang le plus proche */
    private static function percentile(array $sorted, float $p): int
    {
        return $sorted[max(0, (int) ceil($p * \count($sorted)) - 1)];
    }

    /**
     * @param list<int> $sorted
     *
     * @return list<array{from: int, to: int, count: int}>
     */
    private static function histogram(array $sorted): array
    {
        $min = $sorted[0];
        $width = max(1, (int) ceil(($sorted[array_key_last($sorted)] - $min + 1) / self::BINS));
        $bins = [];
        foreach ($sorted as $total) {
            $i = intdiv($total - $min, $width);
            $bins[$i] ??= ['from' => $min + $i * $width, 'to' => $min + ($i + 1) * $width - 1, 'count' => 0];
            ++$bins[$i]['count'];
        }

        // Classes vides comprises, pour un axe continu.
        $out = [];
        for ($i = 0, $n = array_key_last($bins); $i <= $n; ++$i) {
            $out[] = $bins[$i] ?? ['from' => $min + $i * $width, 'to' => $min + ($i + 1) * $width - 1, 'count' => 0];
        }

        return $out;
    }
}
