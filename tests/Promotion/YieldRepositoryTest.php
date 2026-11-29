<?php

namespace App\Tests\Promotion;

use App\Promotion\YieldRepository;
use App\Tests\Storage\TestDatabase;
use PHPUnit\Framework\TestCase;

final class YieldRepositoryTest extends TestCase
{
    public function testUtiliseLesMesuresDeLaRecetteDes30(): void
    {
        $db = TestDatabase::withCatalog();
        TestDatabase::observe($db, 'jute-scrap-to-wool-scrap', array_fill(0, 30, 50));
        TestDatabase::observe($db, 'green-wood-plank-to-soft-wood-plank', [200]);

        $samples = (new YieldRepository($db, TestDatabase::catalog()))->samples('jute-scrap-to-wool-scrap');

        self::assertSame('recipe', $samples->source);
        self::assertSame('250x40', $samples->group);
        self::assertSame(array_fill(0, 30, 50), $samples->values);
        self::assertSame(40, $samples->minimum);
    }

    public function testSinonCellesDuGroupe(): void
    {
        $db = TestDatabase::withCatalog();
        TestDatabase::observe($db, 'jute-scrap-to-wool-scrap', [90, 50]);
        TestDatabase::observe($db, 'pile-of-glittering-dust-to-pile-of-shimmering-dust', [60]);
        TestDatabase::observe($db, 'tiny-scale-to-small-scale', [15]);

        $samples = (new YieldRepository($db, TestDatabase::catalog()))->samples('jute-scrap-to-wool-scrap');

        self::assertSame('group', $samples->source);
        self::assertSame([50, 60, 90], $samples->values);
        self::assertEqualsWithDelta(200 / 3, $samples->mean, 0.001);
    }

    public function testLesSaisiesGroupeesComptentPourLaMoyenneSeulement(): void
    {
        $db = TestDatabase::withCatalog();
        TestDatabase::observe($db, 'jute-scrap-to-wool-scrap', [60]);
        // « 10 promotions → 900 » : 90 en moyenne, mais pas une mesure d'une promotion.
        TestDatabase::observe($db, 'jute-scrap-to-wool-scrap', [900], promotions: 10);

        $samples = (new YieldRepository($db, TestDatabase::catalog()))->samples('jute-scrap-to-wool-scrap');

        self::assertSame([60], $samples->values);
        self::assertEqualsWithDelta(960 / 11, $samples->mean, 0.001);
    }

    public function testSansMesureLeMinimumGaranti(): void
    {
        $db = TestDatabase::withCatalog();
        TestDatabase::observe($db, 'gold-ore-to-platinum-ore', [80]);

        $samples = (new YieldRepository($db, TestDatabase::catalog()))->samples('iron-ore-to-platinum-ore');

        self::assertSame('none', $samples->source);
        self::assertSame('250x20', $samples->group);
        self::assertSame([20], $samples->values);
        self::assertSame(0, $samples->measures());
    }

    public function testToutesLesRecettesEnUneFois(): void
    {
        $db = TestDatabase::withCatalog();
        TestDatabase::observe($db, 'tiny-scale-to-small-scale', [15, 20]);

        $all = (new YieldRepository($db, TestDatabase::catalog()))->all();

        self::assertCount(84, $all);
        self::assertSame([15, 20], $all['bone-chip-to-bone-shard']->values);
        self::assertSame('none', $all['jute-scrap-to-wool-scrap']->source);
    }
}
