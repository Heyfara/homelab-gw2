<?php

namespace App\Tests\Observation;

use App\Gw2\Gw2Api;
use App\Market\Market;
use App\Market\PriceMode;
use App\Observation\ObservationService;
use App\Profile\ProfileSettings;
use App\Profile\ProfileSettingsRepository;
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
 * Bouts d'os → éclats (50 au départ), 30 mesures à 20. Prix fictifs : achat
 * 100 c, vente 120 c → vendre 1 = 85 c en immédiat, 101 c en patient.
 */
final class ObservationServiceTest extends TestCase
{
    private Database $db;

    private function service(): ObservationService
    {
        $this->db = TestDatabase::withCatalog();
        TestDatabase::observe($this->db, 'bone-chip-to-bone-shard', array_fill(0, 30, 20), source: 'silveress-2014');
        $client = new MockHttpClient(static function (string $method, string $url): JsonMockResponse {
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

            return new JsonMockResponse(array_map(static fn (string $id): array => [
                'id' => (int) $id,
                'buys' => [['listings' => 1, 'unit_price' => 100, 'quantity' => 1000]],
                'sells' => [['listings' => 1, 'unit_price' => 120, 'quantity' => 1000]],
            ], explode(',', $query['ids'])));
        }, 'https://api.guildwars2.com');
        $catalog = TestDatabase::catalog();

        return new ObservationService(
            $this->db, $catalog, new YieldRepository($this->db, $catalog), new Simulator(),
            new Market(new Gw2Api($client), new ArrayAdapter(), new MockClock(), new \App\Gw2\BackgroundRefresh(new ArrayAdapter(), new \Psr\Log\NullLogger())),
            new ProfileSettingsRepository($this->db), new MockClock('2026-11-27 20:00:00'),
        );
    }

    public function testEnregistreAvecLesPrixDuMomentEtLeProfitPrevu(): void
    {
        $service = $this->service();

        $id = $service->record('alice', 'bone-chip-to-bone-shard', 2, 50);

        $row = $this->db->pdo()->query("SELECT profile, source, promotions, quantity_total, observed_at, price_mode, stone_value, crystal_value, expected_quantity, expected_median FROM observations WHERE id = $id")->fetch();
        // Ingrédients : 100 bouts + 2 éclats + 10 poussières, tous à 85 c ; pierres à 0. Prévu : médiane 40 éclats.
        self::assertSame(['profile' => 'alice', 'source' => 'alice', 'promotions' => 2, 'quantity_total' => 50, 'observed_at' => '2026-11-27T20:00:00+00:00',
            'price_mode' => 'instant', 'stone_value' => 0, 'crystal_value' => 0, 'expected_quantity' => 40, 'expected_median' => 40 * 85 - 112 * 85], $row);
        self::assertSame(
            [[24342, 'input', 100, 100, 120], [24343, 'input', 2, 100, 120], [24273, 'input', 10, 100, 120], [20796, 'input', 2, null, null], [24343, 'output', 50, 100, 120]],
            $this->db->pdo()->query("SELECT item_id, role, quantity, buy_price, sell_price FROM observation_prices WHERE observation_id = $id ORDER BY rowid")->fetchAll(\PDO::FETCH_NUM),
        );
    }

    public function testListeAvecProfitReelEtEcart(): void
    {
        $service = $this->service();
        $service->record('alice', 'bone-chip-to-bone-shard', 2, 50);
        $service->record('bob', 'bone-chip-to-bone-shard', 1, 20);

        $list = $service->list('alice');

        self::assertCount(1, $list);
        $entry = $list[0];
        self::assertSame('bone-chip-to-bone-shard', $entry['recipeId']);
        self::assertSame(2, $entry['promotions']);
        self::assertSame(50, $entry['quantity']);
        self::assertSame(40, $entry['expectedQuantity']);
        self::assertSame(50 * 85 - 112 * 85, $entry['profit']);
        self::assertSame(40 * 85 - 112 * 85, $entry['expectedProfit']);
        self::assertSame(10 * 85, $entry['luck']);
    }

    public function testLeProfitSuitLeModeEtLesValeursFigesALaSaisie(): void
    {
        $service = $this->service();
        (new ProfileSettingsRepository($this->db))->save('alice', new ProfileSettings(30, 0, PriceMode::Patient));
        $service->record('alice', 'bone-chip-to-bone-shard', 2, 50);
        // Changer les réglages ensuite ne change pas une saisie passée.
        (new ProfileSettingsRepository($this->db))->save('alice', ProfileSettings::defaults());

        self::assertSame(50 * 101 - 112 * 101 - 2 * 30, $service->list('alice')[0]['profit']);
    }

    public function testModifierEtSupprimerSeulementSesSaisies(): void
    {
        $service = $this->service();
        $id = $service->record('alice', 'bone-chip-to-bone-shard', 2, 50);

        $service->update('alice', $id, 3, 70);
        $entry = $service->list('alice')[0];
        self::assertSame([3, 70, 60], [$entry['promotions'], $entry['quantity'], $entry['expectedQuantity']]);
        self::assertSame(70 * 85 - 168 * 85, $entry['profit']);

        try {
            $service->delete('bob', $id);
            self::fail('Saisie d’un autre profil supprimée');
        } catch (\OutOfBoundsException) {
        }
        $service->delete('alice', $id);
        self::assertSame([], $service->list('alice'));
        self::assertSame(0, (int) $this->db->pdo()->query('SELECT COUNT(*) FROM observation_prices')->fetchColumn());
    }

    public function testRefuseUneQuantiteImpossible(): void
    {
        $service = $this->service();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('au moins 14');

        // Minimum garanti : 7 par promotion.
        $service->record('alice', 'bone-chip-to-bone-shard', 2, 10);
    }
}
