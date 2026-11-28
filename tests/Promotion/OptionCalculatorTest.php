<?php

namespace App\Tests\Promotion;

use App\Gw2\Gw2Api;
use App\Market\Fees;
use App\Market\Market;
use App\Market\PriceMode;
use App\Profile\ProfileSettings;
use App\Promotion\Option;
use App\Promotion\OptionCalculator;
use App\Promotion\Simulator;
use App\Promotion\YieldRepository;
use App\Storage\Database;
use App\Tests\Storage\TestDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

/**
 * Os : fragment (24342) → éclat (24343) → os (24344), 50 au départ.
 * Prix fictifs : achat 100 c, vente 120 c pour tout, carnet profond.
 * Vendre 1 = 85 c net en immédiat, acheter 1 = 120 c.
 */
final class OptionCalculatorTest extends TestCase
{
    private const int CHIP = 24342;
    private const int SHARD = 24343;
    private const int BONE = 24344;
    private const int SHIMMERING = 24273;
    private const int ANCIENT = 24358;

    private static function calculator(int $yield): OptionCalculator
    {
        $db = TestDatabase::withCatalog();
        TestDatabase::observe($db, 'bone-chip-to-bone-shard', array_fill(0, 30, $yield));
        TestDatabase::observe($db, 'bone-shard-to-bone', array_fill(0, 30, $yield));

        return new OptionCalculator(TestDatabase::catalog(), new YieldRepository($db, TestDatabase::catalog()), self::market(), new Simulator());
    }

    private static function market(): Market
    {
        $client = new MockHttpClient(static function (string $method, string $url): JsonMockResponse {
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

            return new JsonMockResponse(array_map(static fn (string $id): array => [
                'id' => (int) $id,
                'buys' => [['listings' => 1, 'unit_price' => 100, 'quantity' => 1_000_000]],
                'sells' => [['listings' => 1, 'unit_price' => 120, 'quantity' => 1_000_000]],
            ], explode(',', $query['ids'])));
        }, 'https://api.guildwars2.com');

        return new Market(new Gw2Api($client), new ArrayAdapter(), new MockClock(), new \App\Gw2\BackgroundRefresh(new ArrayAdapter(), new \Psr\Log\NullLogger()));
    }

    /** @param list<Option> $options */
    private static function option(array $options, string $kind): Option
    {
        foreach ($options as $option) {
            if ($option->kind === $kind) {
                return $option;
            }
        }
        self::fail("Option $kind absente");
    }

    public function testVendrePromouvoirEnchainer(): void
    {
        $c = self::calculator(20)->compare(self::CHIP, 500, ProfileSettings::defaults());

        self::assertSame(['sell', 'promote', 'chain'], array_map(static fn (Option $o) => $o->kind, $c->options));

        $sell = self::option($c->options, 'sell');
        self::assertSame(500 * Fees::net(100), $sell->value->median);
        self::assertSame(0, $sell->gain->median);
        self::assertSame(500, $sell->inputUsed);
        self::assertSame([], $sell->fromStock);
        self::assertSame([], self::option($c->options, 'promote')->fromStock, 'rien d\'autre en stock que le matériau évalué');
        self::assertNull($sell->outputQuantity);

        // 10 promotions : 200 éclats vendus 17 000, achats 10 éclats (catalyseur) + 50 poussières = 7 200.
        $promote = self::option($c->options, 'promote');
        self::assertSame(['bone-chip-to-bone-shard'], $promote->recipes);
        self::assertSame(10, $promote->promotions);
        self::assertSame(500, $promote->inputUsed);
        self::assertSame(200, $promote->outputQuantity?->median);
        self::assertSame(17000 - 7200, $promote->value->median);
        self::assertSame(17000 - 7200 - 42500, $promote->gain->median);
        self::assertSame([[self::SHARD, 10, 1200], [self::SHIMMERING, 50, 6000]], array_map(static fn ($p) => [$p->itemId, $p->quantity, $p->cost], $promote->purchases));
        self::assertSame([[20796, 10, 0]], array_map(static fn ($b) => [$b->itemId, $b->quantity, $b->cost], $promote->bound));

        // Puis 200 éclats → 4 promotions : 80 os vendus 6 800, achats 4 os + 20 poussières radieuses = 2 880.
        $chain = self::option($c->options, 'chain');
        self::assertSame(['bone-chip-to-bone-shard', 'bone-shard-to-bone'], $chain->recipes);
        self::assertSame(4, $chain->secondPromotions?->median);
        self::assertSame(500, $chain->inputUsed);
        self::assertSame(80, $chain->outputQuantity?->median, 'produit final : os');
        self::assertSame(6800 - 7200 - 2880, $chain->value->median);

        self::assertSame('sell', $c->recommended()->kind);
    }

    public function testCeQueJePossedeVautSonPrixDeVente(): void
    {
        $c = self::calculator(20)->compare(self::CHIP, 500, ProfileSettings::defaults(), holdings: [self::CHIP => 500, self::SHIMMERING => 50]);

        // Les 50 poussières possédées coûtent ce qu'elles rapporteraient (50 × 85), pas leur prix d'achat.
        $promote = self::option($c->options, 'promote');
        self::assertSame(17000 - 1200 - 50 * 85, $promote->value->median);
        self::assertSame([self::SHARD], array_map(static fn ($p) => $p->itemId, $promote->purchases));
        self::assertSame([[self::SHIMMERING, 50, 50 * 85]], array_map(static fn ($p) => [$p->itemId, $p->quantity, $p->cost], $promote->fromStock), 'pris dans le stock, à leur valeur de vente');

        $chain = self::option($c->options, 'chain');
        self::assertSame([[self::SHIMMERING, 50, 50 * 85]], array_map(static fn ($p) => [$p->itemId, $p->quantity, $p->cost], $chain->fromStock));
    }

    public function testValeurDesPierres(): void
    {
        $c = self::calculator(20)->compare(self::CHIP, 500, new ProfileSettings(100, 0, PriceMode::Instant));

        self::assertSame(17000 - 7200 - 10 * 100, self::option($c->options, 'promote')->value->median);
    }

    public function testRecommandeLeMeilleurGainMedian(): void
    {
        $c = self::calculator(60)->compare(self::CHIP, 500, ProfileSettings::defaults());

        // Promouvoir : 600 éclats → 51 000 − 7 200 = 43 800.
        self::assertSame(43800, self::option($c->options, 'promote')->value->median);
        // Enchaîner : 600 éclats → 12 promotions → 720 os = 61 200 − 7 200 − 12 × 720.
        self::assertSame(61200 - 7200 - 8640, self::option($c->options, 'chain')->value->median);
        self::assertSame('chain', $c->recommended()->kind);
        self::assertFalse($c->recommended()->riskierThanSelling);
    }

    public function testNombreDePromotionsChoisi(): void
    {
        $c = self::calculator(20)->compare(self::CHIP, 500, ProfileSettings::defaults(), promotions: 3);

        $promote = self::option($c->options, 'promote');
        self::assertSame(3, $promote->promotions);
        // 60 éclats + les 350 fragments restants vendus − achats (3 × 120 + 15 × 120).
        self::assertSame(60 * 85 + 350 * 85 - 360 - 1800, $promote->value->median);
    }

    public function testPasAssezPourPromouvoir(): void
    {
        $c = self::calculator(20)->compare(self::CHIP, 30, ProfileSettings::defaults());

        $promote = self::option($c->options, 'promote');
        self::assertFalse($promote->available);
        self::assertStringContainsString('50', (string) $promote->unavailableReason);
        self::assertSame('sell', $c->recommended()->kind);
    }

    public function testDernierPalierSeVendSeulement(): void
    {
        $c = self::calculator(20)->compare(self::ANCIENT, 100, ProfileSettings::defaults());

        self::assertSame(['sell'], array_map(static fn (Option $o) => $o->kind, $c->options));
    }
}
