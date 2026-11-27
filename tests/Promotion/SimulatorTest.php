<?php

namespace App\Tests\Promotion;

use App\Promotion\Simulator;
use App\Promotion\YieldSamples;
use PHPUnit\Framework\TestCase;

final class SimulatorTest extends TestCase
{
    public function testSansMesureLeTotalEstLeMinimumGaranti(): void
    {
        $samples = YieldSamples::none('a-to-b', '250x20', 20);

        $d = (new Simulator())->simulate($samples, 3);

        self::assertSame([60, 60, 60, 60], [$d->guaranteed, $d->p10, $d->median, $d->p90]);
        self::assertSame(0, $d->measures);
        self::assertSame('none', $d->source);
    }

    public function testUnePromotionUtiliseLesMesuresTellesQuelles(): void
    {
        $samples = new YieldSamples('a-to-b', '50x7', 'recipe', range(1, 10), 5.5, 1);

        $d = (new Simulator())->simulate($samples, 1);

        self::assertSame([1, 5, 9], [$d->p10, $d->median, $d->p90]);
        self::assertSame(1, $d->guaranteed);
        self::assertSame(5.5, $d->mean);
        self::assertSame(10, $d->measures);
    }

    public function testMemeRecetteMemeNombreMemeResultat(): void
    {
        $samples = new YieldSamples('a-to-b', '250x40', 'group', [40, 50, 75, 80, 120, 200], 94.2, 1);
        $simulator = new Simulator();

        self::assertEquals($simulator->simulate($samples, 8), $simulator->simulate($samples, 8));
    }

    public function testLeHasardCompteMoinsAvecBeaucoupDePromotions(): void
    {
        $samples = new YieldSamples('a-to-b', '250x40', 'group', [40, 45, 50, 60, 70, 75, 80, 100, 140, 200], 86.0, 40);
        $simulator = new Simulator();

        $one = $simulator->simulate($samples, 1);
        $many = $simulator->simulate($samples, 50);

        $spread = static fn ($d): float => ($d->p90 - $d->p10) / $d->median;
        self::assertLessThan($spread($one) / 3, $spread($many));
        // La médiane d'un gros lot se rapproche de la moyenne × k.
        self::assertEqualsWithDelta(86.0 * 50, $many->median, 86.0 * 50 * 0.05);
        self::assertSame(2000, $many->guaranteed);
    }

    public function testHistogrammeDesTirages(): void
    {
        $samples = new YieldSamples('a-to-b', '250x40', 'group', [40, 60, 80, 100, 200], 96.0, 1);

        $d = (new Simulator())->simulate($samples, 10);

        self::assertSame(Simulator::DRAWS, array_sum(array_column($d->histogram, 'count')));
        self::assertLessThanOrEqual(Simulator::BINS, \count($d->histogram));
        $first = $d->histogram[0];
        $last = $d->histogram[array_key_last($d->histogram)];
        self::assertLessThanOrEqual($d->p10, $first['from']);
        self::assertGreaterThanOrEqual($d->p90, $last['to']);
    }
}
