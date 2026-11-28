<?php

namespace App\Tests\Stock;

use App\Gw2\BackgroundRefresh;
use App\Gw2\Gw2Api;
use App\Stock\StockReader;
use App\Tests\Http\FakeGw2Api;
use App\Tests\Storage\TestDatabase;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;

final class StockReaderTest extends TestCase
{
    private const array ALL = ['account', 'inventories', 'characters', 'wallet', 'tradingpost'];

    private BackgroundRefresh $refresh;

    private function reader(?ArrayAdapter $cache = null, ?MockClock $clock = null): StockReader
    {
        FakeGw2Api::$accountCalls = 0;
        $this->refresh = new BackgroundRefresh(new ArrayAdapter(), new NullLogger());

        return new StockReader(
            new Gw2Api(new MockHttpClient(new FakeGw2Api(), 'https://api.guildwars2.com')),
            TestDatabase::catalog(),
            $cache ?? new ArrayAdapter(),
            $clock ?? new MockClock('2026-11-27 19:00:00'),
            $this->refresh,
        );
    }

    public function testAdditionneToutesLesSources(): void
    {
        $stock = $this->reader()->read('alice', 'cle-complete', self::ALL);

        self::assertSame(610, $stock->quantity(24342));
        self::assertSame(['materials' => 500, 'bank' => 100, 'characters' => 2, 'delivery' => 8], $stock->items[24342]);
        self::assertSame(50, $stock->quantity(24273));
        self::assertSame(3, $stock->quantity(20796));
        self::assertSame(0, $stock->quantity(12345), 'hors catalogue : ignoré');
        self::assertSame(120, $stock->spiritShards);
        self::assertSame([], $stock->skipped);
        self::assertSame('2026-11-27T19:00:00+00:00', $stock->fetchedAt);
        self::assertSame([24342 => 610, 24273 => 50, 20796 => 3], $stock->holdings());
    }

    public function testSauteLesSourcesSansDroit(): void
    {
        $stock = $this->reader()->read('alice', 'cle-complete', ['account', 'wallet', 'tradingpost']);

        self::assertSame(8, $stock->quantity(24342));
        self::assertSame(['materials', 'bank', 'shared', 'characters'], $stock->skipped);
        self::assertSame(120, $stock->spiritShards);
    }

    public function testCoffreDesGuildesDirigees(): void
    {
        $stock = $this->reader()->read('alice', 'cle-chef', [...self::ALL, 'guilds']);

        self::assertSame(650, $stock->quantity(24342));
        self::assertSame(40, $stock->items[24342]['guild']);
        self::assertSame(0, $stock->quantity(12345));
        self::assertSame([], $stock->skipped);
    }

    public function testSansDroitGuildsPasDeCoffreNiDAvertissement(): void
    {
        $stock = $this->reader()->read('alice', 'cle-complete', self::ALL);

        self::assertArrayNotHasKey('guild', $stock->items[24342]);
        self::assertSame([], $stock->skipped, 'droit facultatif : seuls les chefs de guilde en profitent');
    }

    public function testGardeLeStockCinqMinutesSaufRafraichissement(): void
    {
        $cache = new ArrayAdapter();
        $clock = new MockClock('2026-11-27 19:00:00');
        $reader = $this->reader($cache, $clock);

        $reader->read('alice', 'cle-complete', self::ALL);
        $calls = FakeGw2Api::$accountCalls;
        $reader->read('alice', 'cle-complete', self::ALL);
        self::assertSame($calls, FakeGw2Api::$accountCalls);

        $reader->read('alice', 'cle-complete', self::ALL, refresh: true);
        self::assertSame(2 * $calls, FakeGw2Api::$accountCalls);

        self::assertFalse($this->refresh->pending());
    }

    public function testStockPerimeServiPuisRafraichiApresLaReponse(): void
    {
        $cache = new ArrayAdapter();
        $clock = new MockClock('2026-11-27 19:00:00');
        $reader = $this->reader($cache, $clock);
        $reader->read('alice', 'cle-complete', self::ALL);
        $calls = FakeGw2Api::$accountCalls;

        $clock->modify('+6 minutes');
        $stock = $reader->read('alice', 'cle-complete', self::ALL);
        self::assertSame('2026-11-27T19:00:00+00:00', $stock->fetchedAt, 'ancien stock servi tel quel');
        self::assertSame($calls, FakeGw2Api::$accountCalls);
        self::assertTrue($this->refresh->pending());

        $this->refresh->run();
        self::assertSame(2 * $calls, FakeGw2Api::$accountCalls);
        self::assertSame('2026-11-27T19:06:00+00:00', $reader->read('alice', 'cle-complete', self::ALL)->fetchedAt);
        self::assertFalse($this->refresh->pending());
    }

    public function testStockTropAncienRelu(): void
    {
        $cache = new ArrayAdapter();
        $clock = new MockClock('2026-11-27 19:00:00');
        $reader = $this->reader($cache, $clock);
        $reader->read('alice', 'cle-complete', self::ALL);

        $clock->modify('+25 hours');
        self::assertSame('2026-11-28T20:00:00+00:00', $reader->read('alice', 'cle-complete', self::ALL)->fetchedAt);
        self::assertFalse($this->refresh->pending());
    }
}
